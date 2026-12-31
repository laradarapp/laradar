<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\ExecutionIdDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

/**
 * Finds the attempts to run some queued jobs. A ClickHouse failure is not caught: no attempts would read as "has not run".
 */
final readonly class FindJobAttemptsAction
{
    /**
     * How long after it was queued a job is looked for, and how long before an attempt what queued it is. Without a range the
     * read would touch every day that is kept.
     */
    public const int DAYS = 30;

    /**
     * How many attempts of one job are listed. A job that is released again and again can have thousands.
     */
    public const int LATEST = 20;

    private const int DAY = 86_400;

    /**
     * The conditions stand inside, where they reach the whole primary key: the group is that of the class and queue, which a
     * queued job and its attempts have in common. The service adds the environment outside as well, and binds this value.
     * A late replay can have stored an attempt twice, so they are counted by their execution.
     */
    private const string ATTEMPTS = '(SELECT environment_uuid, job_id, execution_id, min(toUnixTimestamp64Micro(timestamp)) AS moment, '
        .'any(toString(outcome)) AS result FROM job_attempt_events '
        .'WHERE environment_uuid = {environment_uuid:UUID} AND group_hash IN {groups:Array(String)} AND job_id IN {jobs:Array(String)} '
        ."AND timestamp >= {from:DateTime('UTC')} AND timestamp < {until:DateTime('UTC')} "
        .'GROUP BY environment_uuid, job_id, execution_id) AS r';

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  list<array{job_id: string, group: string, moment: int}>  $jobs  the hash of the group, and when each was queued in
     *                                                                         microseconds since the epoch
     * @return array<string, array{total: int, rows: list<array{id: string|null, outcome: string, moment: int}>}> by job id, the
     *                                                                                                            latest attempt
     *                                                                                                            first. A job is
     *                                                                                                            absent if its
     *                                                                                                            id is no UUID,
     *                                                                                                            so that nobody
     *                                                                                                            can know. The
     *                                                                                                            id of an attempt
     *                                                                                                            is null if it
     *                                                                                                            leads nowhere
     */
    public function __invoke(EventScope $scope, array $jobs): array
    {
        // An empty id would match every job without one. ClickHouse refuses a value above 128 KiB, which 500 UUIDs never are.
        $jobs = array_values(array_filter($jobs, fn (array $job): bool => Str::isUuid($job['job_id'])));

        if ($jobs === []) {
            return [];
        }

        $ids = array_values(array_unique(array_column($jobs, 'job_id')));
        $moments = array_column($jobs, 'moment');

        $rows = $this->clickHouse->select(
            $scope,
            self::ATTEMPTS,
            [
                'r.job_id', 'count() AS total',
                // It keeps the smallest, so the newest needs the smallest number.
                'groupArraySorted('.self::LATEST.')((-r.moment, r.execution_id, r.result)) AS attempts',
            ],
            'GROUP BY r.job_id',
            [
                'jobs' => $ids,
                'groups' => array_values(array_unique(array_column($jobs, 'group'))),
                // Clocks can disagree.
                'from' => intdiv(min($moments), 1_000_000) - self::DAY,
                'until' => intdiv(max($moments), 1_000_000) + self::DAYS * self::DAY,
            ],
        );

        $found = array_map(fn (array $row): array => [
            'total' => (int) $row['total'],
            'rows' => array_map(fn (array $attempt): array => [
                'id' => ExecutionIdDto::from($attempt[1])?->id,
                'outcome' => $attempt[2],
                'moment' => -$attempt[0],
            ], $row['attempts']),
        ], array_column($rows, null, 'job_id'));

        return [...array_fill_keys($ids, ['total' => 0, 'rows' => []]), ...$found];
    }
}
