<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\DTOs\Alerts\CandidateDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;

/**
 * Finds the newest hour in which too many jobs failed for good. A released attempt is tried again, so it does not count. A
 * ClickHouse failure is not caught: no failed jobs would be wrong.
 */
final readonly class FindFailedJobsAction
{
    private const string FAILED = "AND source = 'job' AND outcome = 'failed'";

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  int  $from  the first hour that counts, in seconds since the epoch
     * @param  int  $threshold  how many in an hour, all jobs together
     */
    public function __invoke(EventScope $scope, int $threshold, int $from): ?CandidateDto
    {
        [$row] = [...$this->clickHouse->select(
            $scope,
            'event_rollups',
            ['toUnixTimestamp(bucket) AS hour', 'toUInt64(sum(events)) AS number'],
            self::FAILED." AND bucket >= {from:DateTime('UTC')} AND bucket <= {now:DateTime('UTC')}
                GROUP BY bucket HAVING number >= {threshold:UInt32} ORDER BY bucket DESC LIMIT 1",
            ['from' => $from, 'now' => now()->getTimestamp(), 'threshold' => $threshold],
        ), null];

        if ($row === null) {
            return null;
        }

        $classes = $this->clickHouse->select(
            $scope,
            'event_rollups',
            ['leftUTF8(labels[1], 500) AS label', 'toUInt64(sum(events)) AS number'],
            self::FAILED." AND bucket = {hour:DateTime('UTC')} GROUP BY label ORDER BY number DESC, label LIMIT ".CandidateDto::MOST_NAMED,
            ['hour' => (int) $row['hour']],
        );

        return CandidateDto::of('', (int) $row['hour'], [
            'count' => (int) $row['number'],
            'top' => array_map(fn (array $class): array => ['label' => $class['label'], 'count' => (int) $class['number']], $classes),
        ]);
    }
}
