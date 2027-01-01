<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\WindowDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\RunsWork;
use App\Services\ClickHouse\EventScope;
use App\Services\Spool\RecordFields;
use InvalidArgumentException;

/**
 * Lists the queries or the outgoing requests that a route, job, command or task ran: each statement or host, and how often. A
 * ClickHouse failure is not caught.
 *
 * What an event says of the execution that made it leaves out a route's domain, a job's queue and a task's schedule, so all of
 * those count.
 */
final readonly class ListWorkAction
{
    public const int LIMIT = 20;

    public const string QUERIES = 'query_events';

    public const string OUTGOING_REQUESTS = 'outgoing_request_events';

    /**
     * What a group of each table is called. Statements are cut before ClickHouse holds them, because they can be very long.
     */
    private const array LABELS = [
        self::QUERIES => 'any(substringUTF8(r.sql, 1, 500)) AS label, max(lengthUTF8(r.sql) > 500) AS is_label_cut, toString(any(r.connection)) AS detail',
        self::OUTGOING_REQUESTS => "any(substringUTF8(r.host, 1, 500)) AS label, max(lengthUTF8(r.host) > 500) AS is_label_cut, '' AS detail",
    ];

    private const string CONDITION = 'AND r.execution_type = {type:String} AND r.execution_name = {name:String} '
        ."AND r.timestamp >= {from:DateTime('UTC')} AND r.timestamp < {until:DateTime('UTC')}";

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * Those that took the longest come first, and `total` is how many there are. `group` is the hash of the statement or host,
     * `is_label_cut` whether it goes on, and `detail` the connection of a query.
     *
     * @param  string  $group  the hash of the route, job, command or task
     * @param  string  $table  QUERIES or OUTGOING_REQUESTS
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function __invoke(EventScope $scope, EventDefinition&RunsWork $definition, string $group, WindowDto $window, string $table): array
    {
        if (! isset(self::LABELS[$table])) {
            throw new InvalidArgumentException('This table does not say what ran its events.');
        }

        $name = $this->name($scope, $definition, $group);

        if ($name === null) {
            return ['rows' => [], 'total' => 0];
        }

        $values = ['type' => $definition->executionType(), 'name' => $name, 'from' => $window->start, 'until' => $window->end()];
        $rows = $this->rank($scope, $table, $values);
        $labels = $rows === [] ? [] : $this->labels($scope, $table, $values, array_column($rows, 'hash'));

        return [
            'rows' => array_map(fn (array $row): array => [
                'group' => $row['hash'],
                'label' => $labels[$row['hash']]['label'] ?? '',
                'is_label_cut' => (bool) ($labels[$row['hash']]['is_label_cut'] ?? false),
                'detail' => $labels[$row['hash']]['detail'] ?? '',
                'total' => (int) $row['total'],
                'total_time' => (int) $row['total_time'],
                'average' => (int) $row['average'],
            ], $rows),
            'total' => count($rows) < self::LIMIT ? count($rows) : $this->count($scope, $table, $values),
        ];
    }

    /**
     * The name as events hold it, which can be shorter than the one that the execution has itself.
     */
    private function name(EventScope $scope, EventDefinition&RunsWork $definition, string $group): ?string
    {
        $rows = $this->clickHouse->select(
            $scope,
            'event_rollups AS r',
            ["{$definition->executionName()} AS name"],
            "AND r.source = '{$definition->source()}' AND r.group_hash = {group:String} GROUP BY r.group_hash",
            ['group' => $group],
        );

        return isset($rows[0]) ? RecordFields::executionName($rows[0]['name']) : null;
    }

    /**
     * Without the labels: an application that writes values into its SQL has a statement for each query, and ClickHouse would
     * hold them all.
     *
     * @param  array<string, string|int>  $values
     * @return list<array<string, mixed>>
     */
    private function rank(EventScope $scope, string $table, array $values): array
    {
        return $this->clickHouse->select(
            $scope,
            "{$table} AS r",
            ['toString(r.group_hash) AS hash', 'count() AS total', 'sum(r.duration) AS total_time', 'intDivOrZero(total_time, total) AS average'],
            self::CONDITION.' GROUP BY r.group_hash ORDER BY total_time DESC, total DESC, r.group_hash LIMIT {limit:UInt32}',
            [...$values, 'limit' => self::LIMIT],
        );
    }

    /**
     * @param  array<string, string|int>  $values
     */
    private function count(EventScope $scope, string $table, array $values): int
    {
        [$row] = $this->clickHouse->select($scope, "{$table} AS r", ['uniqExact(r.group_hash) AS groups'], self::CONDITION, $values);

        return (int) $row['groups'];
    }

    /**
     * @param  array<string, string|int>  $values
     * @param  list<string>  $hashes
     * @return array<string, array<string, mixed>> by hash
     */
    private function labels(EventScope $scope, string $table, array $values, array $hashes): array
    {
        return array_column($this->clickHouse->select(
            $scope,
            "{$table} AS r",
            ['toString(r.group_hash) AS hash', self::LABELS[$table]],
            self::CONDITION.' AND r.group_hash IN {groups:Array(String)} GROUP BY r.group_hash',
            [...$values, 'groups' => $hashes],
        ), null, 'hash');
    }
}
