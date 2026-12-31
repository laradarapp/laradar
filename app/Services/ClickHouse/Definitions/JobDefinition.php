<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Jobs by class and queue: how many were queued, and the attempts to run them. Only an attempt has a duration.
 */
final readonly class JobDefinition extends EventDefinition implements HasGroupPage, RunsWork
{
    private const string QUEUED = "r.outcome = 'queued'";

    private const string ATTEMPT = "r.outcome IN ('processed', 'released', 'failed')";

    private const string PROCESSED = "r.outcome = 'processed'";

    private const string RELEASED = "r.outcome = 'released'";

    private const string FAILED = "r.outcome = 'failed'";

    public function source(): string
    {
        return 'job';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'job' AS source,
                group_hash,
                'queued' AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([class, toString(queue)]) AS labels,
                count() AS events,
                0 AS duration_sum,
                0 AS duration_max,
                quantilesTDigestStateIf(0.95, 0.99)(toUInt64(0), 0) AS duration_quantiles,
                max(timestamp) AS last_seen
            FROM queued_job_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            UNION ALL
            SELECT
                environment_uuid,
                'job' AS source,
                group_hash,
                outcome AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([class, toString(queue)]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen
            FROM job_attempt_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            'job' => 'any(r.labels)[1]',
            'queue' => 'any(r.labels)[2]',
            'queued' => $this->events(self::QUEUED),
            ...$this->series(),
            'total' => $this->events(self::ATTEMPT),
            'average' => $this->nullWithout(self::ATTEMPT, $this->averageDuration(self::ATTEMPT)),
            'p95' => $this->nullWithout(self::ATTEMPT, $this->p95Duration(self::ATTEMPT)),
        ];
    }

    public function sorts(): array
    {
        return ['job', 'queue', 'queued', 'processed', 'released', 'failed', 'total', 'average', 'p95'];
    }

    public function defaultSort(): string
    {
        return 'processed';
    }

    public function searched(): array
    {
        return ['job', 'queue'];
    }

    public function figures(string $when): array
    {
        return [
            // Of both kinds: a queue that no worker empties has events as well.
            'events' => $this->events($when),
            'queued' => $this->events(self::QUEUED." AND {$when}"),
            'attempts' => $this->events(self::ATTEMPT." AND {$when}"),
            'processed' => $this->events(self::PROCESSED." AND {$when}"),
            'released' => $this->events(self::RELEASED." AND {$when}"),
            'failed' => $this->events(self::FAILED." AND {$when}"),
            'average' => $this->averageDuration(self::ATTEMPT." AND {$when}"),
            'p95' => $this->p95Duration(self::ATTEMPT." AND {$when}"),
        ];
    }

    public function headline(): string
    {
        return 'queued';
    }

    public function series(): array
    {
        return [
            'processed' => $this->events(self::PROCESSED),
            'released' => $this->events(self::RELEASED),
            'failed' => $this->events(self::FAILED),
        ];
    }

    public function groupName(): array
    {
        return ['job', 'queue'];
    }

    /**
     * A job that was queued and each attempt to run it are events of their own.
     */
    public function eventTable(): string
    {
        return <<<'SQL'
            (
                SELECT environment_uuid, group_hash, timestamp, execution_id, 'queued' AS outcome, NULL AS attempt, queue, NULL AS duration
                FROM queued_job_events
                UNION ALL
                SELECT environment_uuid, group_hash, timestamp, execution_id, outcome, nullIf(attempt, 0) AS attempt, queue, duration
                FROM job_attempt_events
            ) AS r
            SQL;
    }

    public function eventColumns(): array
    {
        return [
            'time' => 'r.timestamp',
            'outcome' => 'r.outcome',
            // null for a queued job, and where it is not recorded
            'attempt' => 'r.attempt',
            'queue' => 'r.queue',
            'duration' => 'r.duration',
            'execution' => 'r.execution_id',
        ];
    }

    public function isRunByOther(): bool
    {
        return false;
    }

    public function executionType(): string
    {
        return 'job';
    }

    public function executionName(): string
    {
        return 'any(r.labels)[1]';
    }
}
