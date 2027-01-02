<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\DTOs\Alerts\CandidateDto;
use App\DTOs\Alerts\KnownSubjectsDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;

/**
 * Finds exceptions that occurred for the first time, by class and file: a deploy moves their lines. "First" is within what is
 * stored, so after the retention a rare one is new again. A ClickHouse failure is not caught: no exceptions would be wrong.
 */
final readonly class FindNewExceptionsAction
{
    /**
     * Each group of the summary has a class, and a file with a line. The service adds its condition outside, where it does
     * not reach this query, so the environment is named here as well.
     */
    private const string GROUPS = <<<'SQL'
        (
            SELECT
                environment_uuid,
                group_hash,
                any(labels) AS names,
                min(bucket) AS first_bucket,
                sumIf(events, bucket >= {from:DateTime('UTC')}) AS number
            FROM event_rollups
            WHERE environment_uuid = {environment_uuid:UUID} AND source = 'exception' AND bucket <= {now:DateTime('UTC')}
            GROUP BY environment_uuid, group_hash
        ) AS r
        SQL;

    private const string SUBJECT = "lower(hex(MD5(concat(r.names[1], '\\0', replaceRegexpOne(r.names[2], ':[0-9]+$', '')))))";

    private const string NEW = <<<'SQL'
        GROUP BY environment_uuid, subject
        HAVING min(r.first_bucket) >= {from:DateTime('UTC')} AND sum(r.number) >= {threshold:UInt32}
            AND subject NOT IN {known:Array(String)}
        SQL;

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  int  $threshold  how often one must have occurred
     * @param  bool  $withMessages  whether the latest message of each is wanted too
     * @return list<CandidateDto>
     */
    public function __invoke(EventScope $scope, int $threshold, KnownSubjectsDto $known, bool $withMessages = false): array
    {
        $values = ['from' => $known->from, 'now' => now()->getTimestamp(), 'threshold' => $threshold, 'known' => $known->subjects()];

        $rows = array_map(fn (array $row): array => [
            'subject' => $row['subject'],
            'hour' => (int) $row['hour'],
            'label' => $row['label'],
            'place' => $row['place'],
            'count' => (int) $row['number'],
            'group' => $row['group'],
        ], $this->clickHouse->select(
            $scope,
            self::GROUPS,
            [
                self::SUBJECT.' AS subject',
                'toUnixTimestamp(min(r.first_bucket)) AS hour',
                'leftUTF8(any(r.names)[1], 500) AS label',
                // Of the line that occurred most often, to which the finding leads.
                'leftUTF8(argMax(r.names, r.number)[2], 500) AS place',
                'toString(argMax(r.group_hash, r.number)) AS group',
                'toUInt64(sum(r.number)) AS number',
            ],
            self::NEW.' ORDER BY hour DESC, number DESC, subject LIMIT '.KnownSubjectsDto::MOST_READ,
            $values,
        ));

        $candidates = CandidateDto::fromGroups($rows, $known, fn (): array => $this->countAll($scope, $values));

        return $withMessages ? $this->addMessages($scope, $candidates, $known->from) : $candidates;
    }

    /**
     * @param  array<string, string|int|list<string>>  $values
     * @return array{number: int, top: list<array{label: string, place: string, count: int}>}
     */
    private function countAll(EventScope $scope, array $values): array
    {
        $subjects = '(SELECT environment_uuid, '.self::SUBJECT.' AS subject, leftUTF8(any(r.names)[1], 500) AS label, '
            .'leftUTF8(argMax(r.names, r.number)[2], 500) AS place, toUInt64(sum(r.number)) AS number FROM '.self::GROUPS.' '.self::NEW.') AS s';

        [$row] = $this->clickHouse->select(
            $scope,
            $subjects,
            ['toUInt32(count()) AS total', 'groupArraySorted('.CandidateDto::MOST_NAMED.')((-toInt64(s.number), s.label, s.place)) AS top'],
            '',
            $values,
        );

        return [
            'number' => (int) $row['total'],
            'top' => array_map(fn (array $one): array => ['label' => $one[1], 'place' => $one[2], 'count' => -(int) $one[0]], $row['top']),
        ];
    }

    /**
     * @param  list<CandidateDto>  $candidates
     * @return list<CandidateDto>
     */
    private function addMessages(EventScope $scope, array $candidates, int $from): array
    {
        $groups = array_values(array_filter(array_map(fn (CandidateDto $candidate): ?string => $candidate->data['group'] ?? null, $candidates)));

        if ($groups === []) {
            return $candidates;
        }

        $messages = array_column($this->clickHouse->select(
            $scope,
            'event_rollups',
            ['toString(group_hash) AS group', 'leftUTF8(tupleElement(max(latest_message), 2), 500) AS message'],
            "AND source = 'exception' AND group_hash IN {groups:Array(FixedString(32))} AND bucket >= {from:DateTime('UTC')} GROUP BY group_hash",
            ['groups' => $groups, 'from' => $from],
        ), 'message', 'group');

        return array_map(fn (CandidateDto $candidate): CandidateDto => CandidateDto::of(
            $candidate->subject,
            $candidate->hour->getTimestamp(),
            [...$candidate->data, 'message' => $messages[$candidate->data['group']] ?? ''],
        ), $candidates);
    }
}
