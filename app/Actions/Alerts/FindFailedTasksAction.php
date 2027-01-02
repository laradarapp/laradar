<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\DTOs\Alerts\CandidateDto;
use App\DTOs\Alerts\KnownSubjectsDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;

/**
 * Finds scheduled tasks that failed, each with its newest hour that counts, so that one finding covers all that is caught up
 * with. A ClickHouse failure is not caught: no failures would be wrong.
 */
final readonly class FindFailedTasksAction
{
    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  int  $threshold  how often one must have failed in an hour
     * @return list<CandidateDto>
     */
    public function __invoke(EventScope $scope, int $threshold, KnownSubjectsDto $known): array
    {
        $values = ['from' => $known->from, 'now' => now()->getTimestamp(), 'threshold' => $threshold];

        if ($known->subjects() !== []) {
            $values += ['subjects' => $known->subjects(), 'times' => $known->times()];
        }

        $rows = array_map(fn (array $row): array => [
            'subject' => $row['subject'],
            'hour' => (int) $row['hour'],
            'label' => $row['label'],
            'place' => $row['place'],
            'count' => (int) $row['number'],
            'group' => $row['subject'],
        ], $this->clickHouse->select(
            $scope,
            $this->failures($known),
            [
                'r.subject AS subject',
                'toUnixTimestamp(max(r.bucket)) AS hour',
                'leftUTF8(argMax(r.names, r.bucket)[1], 500) AS label',
                'leftUTF8(argMax(r.names, r.bucket)[2], 500) AS place',
                'toUInt64(argMax(r.number, r.bucket)) AS number',
            ],
            'GROUP BY r.subject ORDER BY hour DESC, subject LIMIT '.KnownSubjectsDto::MOST_READ,
            $values,
        ));

        return CandidateDto::fromGroups($rows, $known, fn (): array => $this->countAll($scope, $known, $values));
    }

    /**
     * Each task and hour that counts. The service adds its condition outside, where it does not reach this query, so the
     * environment is named here as well.
     */
    private function failures(KnownSubjectsDto $known): string
    {
        // ClickHouse cannot look anything up in two empty lists.
        $isNew = $known->subjects() === []
            ? ''
            : 'AND toUnixTimestamp(bucket) >= transform(subject, {subjects:Array(String)}, {times:Array(UInt32)}, toUInt32(0))';

        return <<<SQL
            (
                SELECT
                    environment_uuid,
                    toString(group_hash) AS subject,
                    bucket,
                    any(labels) AS names,
                    sum(events) AS number
                FROM event_rollups
                WHERE environment_uuid = {environment_uuid:UUID} AND source = 'scheduled_task' AND outcome IN ('failed', 'failed_untimed')
                    AND bucket >= {from:DateTime('UTC')} AND bucket <= {now:DateTime('UTC')}
                GROUP BY environment_uuid, subject, bucket
                HAVING number >= {threshold:UInt32} {$isNew}
            ) AS r
            SQL;
    }

    /**
     * @param  array<string, string|int|list<string>>  $values
     * @return array{number: int, top: list<array{label: string, place: string, count: int}>}
     */
    private function countAll(EventScope $scope, KnownSubjectsDto $known, array $values): array
    {
        $tasks = '(SELECT environment_uuid, subject, leftUTF8(argMax(r.names, r.bucket)[1], 500) AS label, '
            .'leftUTF8(argMax(r.names, r.bucket)[2], 500) AS place, toUInt64(argMax(r.number, r.bucket)) AS number FROM '
            .$this->failures($known).' GROUP BY environment_uuid, subject) AS s';

        [$row] = $this->clickHouse->select(
            $scope,
            $tasks,
            ['toUInt32(count()) AS total', 'groupArraySorted('.CandidateDto::MOST_NAMED.')((-toInt64(s.number), s.label, s.place)) AS top'],
            '',
            $values,
        );

        return [
            'number' => (int) $row['total'],
            'top' => array_map(fn (array $one): array => ['label' => $one[1], 'place' => $one[2], 'count' => -(int) $one[0]], $row['top']),
        ];
    }
}
