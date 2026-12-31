<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\ExecutionIdDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;

/**
 * Finds what some executions were: a request, a job attempt, a command or a run of a scheduled task. A ClickHouse failure is
 * not caught.
 */
final readonly class FindExecutionsAction
{
    /**
     * The conditions stand in every part of the union, where they reach the primary key and the index. The service adds the
     * environment outside as well, and binds this value.
     */
    private const string CONDITION = 'WHERE environment_uuid = {environment_uuid:UUID} '
        .'AND execution_id IN {executions:Array(String)} AND toDate(timestamp) IN {days:Array(Date)}';

    /**
     * What each table says of an execution, with the same columns. A task in the background has no duration, and neither has
     * one that was skipped.
     */
    private const array TABLES = [
        'request_events' => "'request' AS type, trimRight(concat(method, ' ', domain, path)) AS name, toString(status) AS result, "
            ."toNullable(duration) AS duration, user, '' AS queue, '' AS job_id, 0 AS attempt, '' AS expression, server",
        'job_attempt_events' => "'job' AS type, class AS name, toString(outcome) AS result, "
            ."toNullable(duration) AS duration, '' AS user, toString(queue) AS queue, job_id, attempt, '' AS expression, server",
        'command_events' => "'command' AS type, name, toString(outcome) AS result, "
            ."toNullable(duration) AS duration, '' AS user, '' AS queue, '' AS job_id, 0 AS attempt, '' AS expression, server",
        'scheduled_task_events' => "'scheduled_task' AS type, name, toString(outcome) AS result, "
            ."if(is_timed = 1, duration, NULL) AS duration, '' AS user, '' AS queue, '' AS job_id, 0 AS attempt, expression, server",
    ];

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>> by id. `moment` is in microseconds since the epoch: the start, or the end
     *                                             of what has no duration. An execution without a record of its own is
     *                                             absent. An `attempt` of 0 and an empty `server` are not recorded
     */
    public function __invoke(EventScope $scope, array $ids): array
    {
        $ids = array_values(array_filter(array_map(ExecutionIdDto::from(...), $ids)));

        if ($ids === []) {
            return [];
        }

        $parts = array_map(
            fn (string $columns, string $table): string => "SELECT environment_uuid, execution_id, timestamp, toString(group_hash) AS hash, {$columns} "
                ."FROM {$table} ".self::CONDITION,
            self::TABLES, array_keys(self::TABLES),
        );

        $rows = $this->clickHouse->select(
            $scope,
            '('.implode(' UNION ALL ', $parts).') AS r',
            [
                'r.execution_id AS id', 'r.type', 'r.name', 'r.result', 'toUnixTimestamp64Micro(r.timestamp) AS moment', 'r.duration',
                'r.hash AS group', 'r.user', 'r.queue', 'r.job_id', 'r.attempt', 'r.expression',
                'r.server',
            ],
            // A late replay can have stored a record twice.
            'ORDER BY r.timestamp LIMIT 1 BY r.execution_id',
            [
                'executions' => array_map(fn (ExecutionIdDto $id): string => $id->id, $ids),
                'days' => array_values(array_unique(array_merge(...array_map(fn (ExecutionIdDto $id): array => $id->days(), $ids)))),
            ],
        );

        return array_column($rows, null, 'id');
    }
}
