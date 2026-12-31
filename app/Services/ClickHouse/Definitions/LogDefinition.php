<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Log lines. They have no groups: the chart counts them by class of level, and the table lists the lines themselves.
 */
final readonly class LogDefinition extends EventDefinition
{
    /**
     * Those of Laravel, the gravest first. An application may write them in capitals.
     */
    public const array LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    public function source(): string
    {
        return 'log';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'log' AS source,
                repeat('0', 32) AS group_hash,
                multiIf(
                    lower(level) IN ('emergency', 'alert', 'critical', 'error'), 'error',
                    lower(level) = 'warning', 'warning',
                    'info'
                ) AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                count() AS events,
                max(timestamp) AS last_seen
            FROM log_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    /**
     * Of one line, not of a group.
     */
    public function columns(): array
    {
        return [
            'time' => 'r.timestamp',
            'level' => 'r.level',
            'message' => 'r.message',
            'context' => 'r.context',
            'execution' => 'r.execution_id',
            'execution_type' => 'r.execution_type',
            'execution_name' => 'r.execution_name',
        ];
    }

    public function sorts(): array
    {
        return ['time'];
    }

    public function defaultSort(): string
    {
        return 'time';
    }

    public function searched(): array
    {
        return ['r.message'];
    }

    public function figures(string $when): array
    {
        return ['events' => $this->events($when)];
    }

    public function headline(): string
    {
        return 'events';
    }

    public function series(): array
    {
        return [
            'info' => $this->events("r.outcome = 'info'"),
            'warning' => $this->events("r.outcome = 'warning'"),
            'error' => $this->events("r.outcome = 'error'"),
        ];
    }
}
