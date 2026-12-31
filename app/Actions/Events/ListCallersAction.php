<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\WindowDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\EventScope;

/**
 * Lists what ran the events of one group: each route, job, command and task, and how often. A ClickHouse failure is not caught.
 */
final readonly class ListCallersAction
{
    public const int LIMIT = 20;

    public function __construct(private ClickHouse $clickHouse, private FindExecutionsAction $findExecutions) {}

    /**
     * Those that took the longest come first, and `total` is how many there are. A type is empty for events that do not say
     * what ran them. The times are null for a type without a duration. `group` is the hash of the route, job, command or task,
     * or null if it is not known.
     *
     * @param  string  $group  its hash
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function __invoke(EventScope $scope, HasGroupPage $definition, string $group, WindowDto $window): array
    {
        $isTimed = array_key_exists('duration', $definition->eventColumns());

        $rows = $this->clickHouse->select(
            $scope,
            $definition->eventTable(),
            [
                'r.execution_type AS type', 'r.execution_name AS name', 'count() AS total',
                ...($isTimed ? ['sum(r.duration) AS total_time', 'intDivOrZero(total_time, total) AS average'] : []),
                // Either can be without a record of its own: the earliest was killed, or the latest is still running.
                'argMin(r.execution_id, r.timestamp) AS earliest',
                'argMax(r.execution_id, r.timestamp) AS latest',
                // Over the callers, not over their events.
                'count() OVER () AS callers',
            ],
            'AND r.group_hash = {group:String} '
                ."AND r.timestamp >= {from:DateTime('UTC')} AND r.timestamp < {until:DateTime('UTC')} "
                .'GROUP BY type, name ORDER BY '.($isTimed ? 'total_time DESC, ' : '').'total DESC, type, name LIMIT {limit:UInt32}',
            ['group' => $group, 'from' => $window->start, 'until' => $window->end(), 'limit' => self::LIMIT],
        );

        $executions = ($this->findExecutions)($scope, [...array_column($rows, 'earliest'), ...array_column($rows, 'latest')]);

        return [
            'rows' => array_map(fn (array $row): array => [
                'type' => $row['type'],
                'name' => $row['name'],
                'total' => (int) $row['total'],
                'total_time' => $isTimed ? (int) $row['total_time'] : null,
                'average' => $isTimed ? (int) $row['average'] : null,
                'group' => $this->groupOf($row, $executions),
            ], $rows),
            'total' => (int) ($rows[0]['callers'] ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $caller
     * @param  array<string, array<string, mixed>>  $executions  by id
     */
    private function groupOf(array $caller, array $executions): ?string
    {
        if ($caller['name'] === '') {
            return null;
        }

        foreach ([$caller['earliest'], $caller['latest']] as $id) {
            if (($executions[$id]['type'] ?? null) === $caller['type']) {
                return $executions[$id]['group'];
            }
        }

        return null;
    }
}
