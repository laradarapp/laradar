<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;

/**
 * Finds the stack trace of one exception. No list reads it, because it is far larger than everything else of an exception. A
 * ClickHouse failure is not caught.
 */
final readonly class FindFramesAction
{
    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * From where it was thrown outwards. Empty if no frames are recorded, or there is no such exception.
     *
     * @param  string  $group  the hash of the exception's group
     * @param  string  $execution  the id of what reported it
     * @param  int  $moment  when, in microseconds since the epoch
     * @return list<array{file: string, line: int, class: string, function: string}>
     */
    public function __invoke(EventScope $scope, string $group, string $execution, int $moment): array
    {
        // The group and the time are the whole primary key.
        $rows = $this->clickHouse->select(
            $scope,
            'exception_events AS r',
            ['r.frames'],
            'AND r.group_hash = {group:String} AND r.timestamp = fromUnixTimestamp64Micro({moment:Int64}) '
                .'AND r.execution_id = {execution:String} LIMIT 1',
            ['group' => $group, 'moment' => $moment, 'execution' => $execution],
        );

        return json_decode($rows[0]['frames'] ?? '', true) ?? [];
    }
}
