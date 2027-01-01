<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\ExecutionIdDto;
use App\DTOs\Events\OpenLineDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;

/**
 * Lists what was recorded during one execution, in the order of time. A ClickHouse failure is not caught: an empty list
 * would read as "nothing happened".
 */
final readonly class ListExecutionEventsAction
{
    public const int LIMIT = 500;

    /** Characters of a label or a detail. */
    private const int TEXT_LIMIT = 500;

    private const int HOUR = 3_600;

    private const int DAY = 86_400;

    /**
     * The conditions stand in every part of the union, where they reach the primary key and the index. The service adds the
     * environment outside as well, and binds this value.
     */
    private const string CONDITION = 'WHERE environment_uuid = {environment_uuid:UUID} AND execution_id = {execution:String} '
        ."AND timestamp >= {from:DateTime('UTC')} AND timestamp < {until:DateTime('UTC')}";

    /**
     * What each table says of an event: its kind, a label, a detail, the hash of its group (log lines have none), its
     * duration, and the id of a queued job. Labels are cut here: 500 whole statements can be 16 MB.
     */
    private const array TABLES = [
        'query_events' => ["'query'", 'sql', 'toString(connection)', 'toString(group_hash)', 'toNullable(duration)', "''"],
        'outgoing_request_events' => ["'outgoing_request'", 'host', 'toString(status)', 'toString(group_hash)', 'toNullable(duration)', "''"],
        'mail_events' => ["'mail'", 'class', "''", 'toString(group_hash)', 'toNullable(duration)', "''"],
        'notification_events' => ["'notification'", 'class', 'toString(channel)', 'toString(group_hash)', 'toNullable(duration)', "''"],
        'queued_job_events' => ["'queued_job'", 'class', 'toString(queue)', 'toString(group_hash)', 'NULL', 'job_id'],
        'cache_events' => ["'cache_event'", 'key', 'toString(event)', 'toString(group_hash)', 'NULL', "''"],
        'log_events' => ["'log'", 'message', 'toString(level)', "''", 'NULL', "''"],
        'exception_events' => ["'exception'", 'class', "concat(if(handled = 1, 'Handled: ', 'Unhandled: '), message)", 'toString(group_hash)', 'NULL', "''"],
    ];

    public function __construct(private ClickHouse $clickHouse, private FindJobAttemptsAction $findAttempts) {}

    /**
     * @param  array<string, mixed>|null  $execution  as FindExecutionsAction gives it, or null if it has no record of its own
     * @return array{rows: list<array<string, mixed>>, total: int} the first rows only. `offset` is in whole microseconds from
     *                                                             the start of the execution or, where that is unknown, from
     *                                                             the first event. It is never below 0. `is_label_cut` and
     *                                                             `is_detail_cut` say whether the text goes on. `attempts` is null for
     *                                                             all but a queued job, and for one whose id is unusable.
     *                                                             `moment` is null for a line that does not open. `position`
     *                                                             is its place among those of its kind and moment, and null
     *                                                             for an exception too
     */
    public function __invoke(EventScope $scope, ExecutionIdDto $id, ?array $execution): array
    {
        $values = $this->values($id, $execution);
        $rows = $this->rows($scope, $values);
        // A record without a duration is stamped with its end.
        $origin = isset($execution['duration']) ? $execution['moment'] : $rows[0]['moment'] ?? 0;

        $attempts = $this->attempts($scope, $rows);
        $positions = [];

        return [
            'rows' => array_map(function (array $row) use ($origin, $attempts, &$positions): array {
                ['kind' => $kind, 'moment' => $moment] = $row;
                $isNamed = OpenLineDto::isNamed($kind);
                $positions[$kind][$moment] ??= 0;

                return [
                    // Two clocks can differ by a few microseconds.
                    'offset' => max(0, $moment - $origin),
                    ...array_diff_key($row, ['moment' => 0, 'job_id' => 0]),
                    'is_label_cut' => (bool) $row['is_label_cut'],
                    'is_detail_cut' => (bool) $row['is_detail_cut'],
                    // With these, what an open line shows is found.
                    'moment' => $isNamed || $kind === 'exception' ? $moment : null,
                    'position' => $isNamed ? $positions[$kind][$moment]++ : null,
                    'attempts' => $attempts[$row['job_id']] ?? null,
                ];
            }, $rows),
            'total' => count($rows) < self::LIMIT ? count($rows) : $this->total($scope, $values),
        ];
    }

    /**
     * @return string the SQL of a label or a detail, as the timeline has it
     */
    public static function cut(string $column): string
    {
        return "substringUTF8({$column}, 1, ".self::TEXT_LIMIT.')';
    }

    /**
     * @return string the SQL of the order that the timeline gives to events of one table and moment. Those that are equal in all of
     *                this show the same, so it does not matter which of them opens
     */
    public static function orderWithin(string $table): string
    {
        [, $label, $detail, $hash, $duration] = self::TABLES[$table];

        return implode(', ', [self::cut($label), self::cut($detail), $hash, $duration]);
    }

    private static function isCut(string $column): string
    {
        return "lengthUTF8({$column}) > ".self::TEXT_LIMIT;
    }

    /**
     * @param  array<string, string|int>  $values
     * @return list<array<string, mixed>>
     */
    private function rows(EventScope $scope, array $values): array
    {
        return $this->clickHouse->select(
            $scope,
            $this->events(),
            [
                'r.kind', 'toUnixTimestamp64Micro(r.timestamp) AS moment', 'r.duration', 'r.label', 'r.is_label_cut', 'r.detail', 'r.is_detail_cut',
                'r.hash AS group', 'r.job_id',
            ],
            // FindLogLineAction finds a line by this order, and orderWithin() repeats it.
            'ORDER BY r.timestamp, r.kind, r.label, r.detail, r.hash, r.duration LIMIT '.self::LIMIT,
            $values,
        );
    }

    /**
     * Of all queued jobs in one read, and none at all without them.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>> by job id
     */
    private function attempts(EventScope $scope, array $rows): array
    {
        return ($this->findAttempts)($scope, array_values(array_filter($rows, fn (array $row): bool => $row['kind'] === 'queued_job')));
    }

    /**
     * @param  array<string, string|int>  $values
     */
    private function total(EventScope $scope, array $values): int
    {
        [$row] = $this->clickHouse->select($scope, $this->events(), ['count() AS total'], '', $values);

        return (int) $row['total'];
    }

    /**
     * One union, so that the order and the limit hold over all kinds.
     */
    private function events(): string
    {
        $parts = array_map(function (array $columns, string $table): string {
            [$kind, $label, $detail, $hash, $duration, $jobId] = $columns;

            return "SELECT environment_uuid, timestamp, {$kind} AS kind, ".self::cut($label).' AS label, '.self::isCut($label).' AS is_label_cut, '
                .self::cut($detail).' AS detail, '.self::isCut($detail)." AS is_detail_cut, {$hash} AS hash, {$duration} AS duration, {$jobId} AS job_id FROM {$table} ".self::CONDITION;
        }, self::TABLES, array_keys(self::TABLES));

        return '('.implode(' UNION ALL ', $parts).') AS r';
    }

    /**
     * The days in which the events are looked for follow from the execution, so that a read touches few of them. Work goes on
     * after the response of a request.
     *
     * @param  array<string, mixed>|null  $execution
     * @return array<string, string|int>
     */
    private function values(ExecutionIdDto $id, ?array $execution): array
    {
        if ($execution === null) {
            return ['execution' => $id->id, 'from' => $id->moment - self::DAY, 'until' => $id->moment + self::DAY];
        }

        $start = intdiv($execution['moment'], 1_000_000);
        $end = intdiv($execution['moment'] + ($execution['duration'] ?? 0), 1_000_000);

        return [
            'execution' => $id->id,
            'from' => min($id->moment, $start) - self::HOUR,
            'until' => max($id->moment, $end) + self::DAY,
        ];
    }
}
