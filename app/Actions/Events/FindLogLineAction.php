<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\ExecutionIdDto;
use App\DTOs\Events\OpenLogLineDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\LogDefinition;
use App\Services\ClickHouse\EventScope;

/**
 * Finds one log line of an execution, with its whole message and its context. The timeline has neither, because 500 of them
 * can be 128 MB. A ClickHouse failure is not caught.
 */
final readonly class FindLogLineAction
{
    public function __construct(private ClickHouse $clickHouse, private LogDefinition $definition) {}

    /**
     * @return array<string, mixed>|null as ListLogsAction gives a line. null if there is none
     */
    public function __invoke(EventScope $scope, ExecutionIdDto $execution, OpenLogLineDto $line): ?array
    {
        $columns = $this->definition->columns();

        // The environment and the time are the whole primary key, and the time leaves one day to read. The order is that of
        // the timeline. Lines that look the same there come in any order, as long as it is always the same one.
        $rows = $this->clickHouse->select(
            $scope,
            'log_events AS r',
            array_map(fn (string $sql, string $name): string => "{$sql} AS {$name}", $columns, array_keys($columns)),
            'AND r.timestamp = fromUnixTimestamp64Micro({moment:Int64}) AND r.execution_id = {execution:String} '
                .'ORDER BY '.ListExecutionEventsAction::cut('r.message').', r.level, cityHash64(r.message, r.context) '
                .'LIMIT 1 OFFSET {position:UInt32}',
            ['moment' => $line->moment, 'execution' => $execution->id, 'position' => $line->position],
        );

        return $rows[0] ?? null;
    }
}
