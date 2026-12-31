<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Requests made with Laravel's HTTP client, by host.
 */
final readonly class OutgoingRequestDefinition extends EventDefinition implements HasGroupPage
{
    public function source(): string
    {
        return 'outgoing_request';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'outgoing_request' AS source,
                group_hash,
                multiIf(
                    status = 0, 'failed',
                    status BETWEEN 100 AND 199, '1xx',
                    status BETWEEN 200 AND 299, '2xx',
                    status BETWEEN 300 AND 399, '3xx',
                    status BETWEEN 400 AND 499, '4xx',
                    status BETWEEN 500 AND 599, '5xx',
                    'other'
                ) AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([host]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen
            FROM outgoing_request_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            'host' => 'any(r.labels)[1]',
            ...$this->eventsByStatus(),
            'failed' => $this->events("r.outcome = 'failed'"),
            'total' => $this->events(),
            'average' => $this->averageDuration(),
            'p95' => $this->p95Duration(),
        ];
    }

    public function sorts(): array
    {
        return ['host', 'success', 'client_errors', 'server_errors', 'failed', 'total', 'average', 'p95'];
    }

    public function defaultSort(): string
    {
        return 'total';
    }

    public function searched(): array
    {
        return ['host'];
    }

    public function figures(string $when): array
    {
        return [
            'events' => $this->events($when),
            ...$this->eventsByStatus($when),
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
        return $this->eventsByStatus();
    }

    public function groupName(): array
    {
        return ['host'];
    }

    public function eventTable(): string
    {
        return 'outgoing_request_events AS r';
    }

    public function eventColumns(): array
    {
        return ['time' => 'r.timestamp', 'status' => 'r.status', 'duration' => 'r.duration', 'execution' => 'r.execution_id'];
    }

    public function isRunByOther(): bool
    {
        return true;
    }
}
