<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Runs of scheduled tasks by name and cron expression. A run in the background counts, but nobody knows how long it took.
 */
final readonly class ScheduledTaskDefinition extends EventDefinition implements HasGroupPage, RunsWork
{
    private const string TIMED = "r.outcome IN ('processed', 'failed')";

    private const string PROCESSED = "r.outcome IN ('processed', 'processed_untimed')";

    private const string SKIPPED = "r.outcome = 'skipped'";

    private const string FAILED = "r.outcome IN ('failed', 'failed_untimed')";

    public function source(): string
    {
        return 'scheduled_task';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'scheduled_task' AS source,
                group_hash,
                if(e.outcome = 'skipped' OR e.is_timed = 1, toString(e.outcome), concat(e.outcome, '_untimed')) AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([name, expression]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen
            FROM scheduled_task_events AS e
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            'task' => 'any(r.labels)[1]',
            'schedule' => 'any(r.labels)[2]',
            ...$this->series(),
            'average' => $this->nullWithout(self::TIMED, $this->averageDuration(self::TIMED)),
            // A task that was only skipped has not run.
            'last_run' => 'maxOrNullIf(r.last_seen, NOT ('.self::SKIPPED.'))',
        ];
    }

    public function sorts(): array
    {
        return ['task', 'schedule', 'processed', 'skipped', 'failed', 'average', 'last_run'];
    }

    public function defaultSort(): string
    {
        return 'processed';
    }

    public function searched(): array
    {
        return ['task', 'schedule'];
    }

    public function figures(string $when): array
    {
        return [
            'events' => $this->events($when),
            'timed' => $this->events(self::TIMED." AND {$when}"),
            'processed' => $this->events(self::PROCESSED." AND {$when}"),
            'skipped' => $this->events(self::SKIPPED." AND {$when}"),
            'failed' => $this->events(self::FAILED." AND {$when}"),
            'average' => $this->averageDuration(self::TIMED." AND {$when}"),
            'p95' => $this->p95Duration(self::TIMED." AND {$when}"),
        ];
    }

    public function headline(): string
    {
        return 'events';
    }

    public function series(): array
    {
        return [
            'processed' => $this->events(self::PROCESSED),
            'skipped' => $this->events(self::SKIPPED),
            'failed' => $this->events(self::FAILED),
        ];
    }

    public function groupName(): array
    {
        return ['task', 'schedule'];
    }

    public function eventTable(): string
    {
        return 'scheduled_task_events AS r';
    }

    public function eventColumns(): array
    {
        return [
            'time' => 'r.timestamp',
            // As in the summary.
            'outcome' => "if(r.outcome = 'skipped' OR r.is_timed = 1, toString(r.outcome), concat(r.outcome, '_untimed'))",
            'duration' => 'if(r.is_timed = 1, r.duration, NULL)',
            'execution' => 'r.execution_id',
        ];
    }

    public function isRunByOther(): bool
    {
        return false;
    }

    public function executionType(): string
    {
        return 'scheduled_task';
    }

    public function executionName(): string
    {
        return 'any(r.labels)[1]';
    }
}
