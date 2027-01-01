<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\ExecutionIdDto;
use App\DTOs\Events\OpenLineDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;

/**
 * Finds one query or outgoing request of an execution. The timeline has only the beginning of a long statement. A ClickHouse
 * failure is not caught.
 */
final readonly class FindExecutionEventAction
{
    /**
     * The table of each kind, and what only its events have.
     */
    private const array TABLES = [
        'query' => ['query_events', ['r.sql', 'r.connection']],
        'outgoing_request' => ['outgoing_request_events', ['r.host', 'r.status']],
    ];

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  OpenLineDto  $line  of one of these kinds
     * @return array<string, mixed>|null null if there is none
     */
    public function __invoke(EventScope $scope, ExecutionIdDto $execution, OpenLineDto $line): ?array
    {
        [$table, $columns] = self::TABLES[$line->kind];

        // The address does not say the group, without which the time is of no use to the primary key. But the time leaves one day to
        // read, and the index on the execution few rows of it.
        $rows = $this->clickHouse->select(
            $scope,
            "{$table} AS r",
            [...$columns, 'r.duration', 'r.execution_type', 'r.execution_name', 'r.group_hash AS group'],
            'AND r.timestamp = fromUnixTimestamp64Micro({moment:Int64}) AND r.execution_id = {execution:String} '
                .'ORDER BY '.ListExecutionEventsAction::orderWithin($table).' LIMIT 1 OFFSET {position:UInt32}',
            ['moment' => $line->moment, 'execution' => $execution->id, 'position' => $line->position],
        );

        return $rows[0] ?? null;
    }
}
