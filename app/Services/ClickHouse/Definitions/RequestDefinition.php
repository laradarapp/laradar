<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Requests by method, domain and path.
 */
final readonly class RequestDefinition extends EventDefinition implements HasGroupPage, RunsWork
{
    public function source(): string
    {
        return 'request';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'request' AS source,
                group_hash,
                multiIf(
                    status BETWEEN 100 AND 199, '1xx',
                    status BETWEEN 200 AND 299, '2xx',
                    status BETWEEN 300 AND 399, '3xx',
                    status BETWEEN 400 AND 499, '4xx',
                    status BETWEEN 500 AND 599, '5xx',
                    'other'
                ) AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([toString(method), domain, path]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen,
                uniqStateIf(user, user != '') AS unique_users
            FROM request_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            'method' => 'any(r.labels)[1]',
            // The domain is empty unless the route names one, and all of it is empty without a route.
            'route' => 'concat(any(r.labels)[2], any(r.labels)[3])',
            ...$this->eventsByStatus(),
            'total' => $this->events(),
            'average' => $this->averageDuration(),
            'p95' => $this->p95Duration(),
        ];
    }

    public function sorts(): array
    {
        return ['method', 'route', 'success', 'client_errors', 'server_errors', 'total', 'average', 'p95'];
    }

    public function defaultSort(): string
    {
        return 'total';
    }

    public function searched(): array
    {
        return ['method', 'any(r.labels)[3]'];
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

    /**
     * @return array<string, string> the series, and the p95 duration of each bar. It is 0 without requests
     */
    public function seriesWithP95(): array
    {
        return [...$this->series(), 'p95' => $this->p95Duration()];
    }

    public function groupName(): array
    {
        return ['method', 'route'];
    }

    public function eventTable(): string
    {
        return 'request_events AS r';
    }

    public function eventColumns(): array
    {
        return ['time' => 'r.timestamp', 'status' => 'r.status', 'user' => 'r.user', 'duration' => 'r.duration', 'execution' => 'r.execution_id'];
    }

    public function isRunByOther(): bool
    {
        return false;
    }

    public function executionType(): string
    {
        return 'request';
    }

    public function executionName(): string
    {
        // Without a route there is no name.
        return "if(any(r.labels)[3] = '', '', concat(any(r.labels)[1], ' ', any(r.labels)[3]))";
    }
}
