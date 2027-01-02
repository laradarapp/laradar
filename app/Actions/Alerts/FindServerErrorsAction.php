<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;

/**
 * Counts the requests that ended in an error of the server, by hour. A ClickHouse failure is not caught: no errors would be
 * wrong.
 */
final readonly class FindServerErrorsAction
{
    /** At night one error in three requests is a third, and says nothing. */
    public const int LEAST_REQUESTS = 100;

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  int  $from  the first hour that is read, in seconds since the epoch
     * @return list<array{hour: int, errors: int, requests: int}> the hours with enough requests to judge, the newest first
     */
    public function __invoke(EventScope $scope, int $from): array
    {
        return array_map(fn (array $row): array => [
            'hour' => (int) $row['hour'], 'errors' => (int) $row['errors'], 'requests' => (int) $row['requests'],
        ], $this->clickHouse->select(
            $scope,
            'event_rollups',
            ['toUnixTimestamp(bucket) AS hour', "toUInt64(sumIf(events, outcome = '5xx')) AS errors", 'toUInt64(sum(events)) AS requests'],
            "AND source = 'request' AND bucket >= {from:DateTime('UTC')} AND bucket <= {now:DateTime('UTC')}
                GROUP BY bucket HAVING requests >= {least:UInt32} ORDER BY bucket DESC",
            ['from' => $from, 'now' => now()->getTimestamp(), 'least' => self::LEAST_REQUESTS],
        ));
    }
}
