<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Artisan commands by name.
 */
final readonly class CommandDefinition extends EventDefinition implements HasGroupPage, RunsWork
{
    private const string SUCCESSFUL = "r.outcome = 'successful'";

    private const string FAILED = "r.outcome = 'failed'";

    public function source(): string
    {
        return 'command';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'command' AS source,
                group_hash,
                outcome AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([name]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen
            FROM command_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            'command' => 'any(r.labels)[1]',
            ...$this->series(),
            'total' => $this->events(),
            'average' => $this->averageDuration(),
            'p95' => $this->p95Duration(),
        ];
    }

    public function sorts(): array
    {
        return ['command', 'successful', 'failed', 'total', 'average', 'p95'];
    }

    public function defaultSort(): string
    {
        return 'total';
    }

    public function searched(): array
    {
        return ['command'];
    }

    public function figures(string $when): array
    {
        return [
            'events' => $this->events($when),
            'successful' => $this->events(self::SUCCESSFUL." AND {$when}"),
            'failed' => $this->events(self::FAILED." AND {$when}"),
            'average' => $this->averageDuration($when),
            'slowest' => $this->longestDuration($when),
            'p95' => $this->p95Duration($when),
            'p99' => $this->p99Duration($when),
        ];
    }

    public function headline(): string
    {
        return 'events';
    }

    public function series(): array
    {
        return ['successful' => $this->events(self::SUCCESSFUL), 'failed' => $this->events(self::FAILED)];
    }

    public function groupName(): array
    {
        return ['command'];
    }

    public function eventTable(): string
    {
        return 'command_events AS r';
    }

    public function eventColumns(): array
    {
        return ['time' => 'r.timestamp', 'outcome' => 'r.outcome', 'duration' => 'r.duration', 'execution' => 'r.execution_id'];
    }

    public function isRunByOther(): bool
    {
        return false;
    }

    public function executionType(): string
    {
        return 'command';
    }

    public function executionName(): string
    {
        return 'any(r.labels)[1]';
    }
}
