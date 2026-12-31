<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Database queries by statement and connection.
 */
final readonly class QueryDefinition extends EventDefinition implements HasGroupPage
{
    public function source(): string
    {
        return 'query';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'query' AS source,
                group_hash,
                '' AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([sql, toString(connection)]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen
            FROM query_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            'query' => 'any(r.labels)[1]',
            'connection' => 'any(r.labels)[2]',
            'total' => $this->events(),
            'total_time' => $this->totalDuration(),
            'average' => $this->averageDuration(),
            'p95' => $this->p95Duration(),
        ];
    }

    public function sorts(): array
    {
        return ['query', 'connection', 'total', 'total_time', 'average', 'p95'];
    }

    public function defaultSort(): string
    {
        return 'total';
    }

    public function searched(): array
    {
        return ['query', 'connection'];
    }

    public function figures(string $when): array
    {
        return [
            'events' => $this->events($when),
            'total_time' => $this->totalDuration($when),
            'average' => $this->averageDuration($when),
            'slowest' => $this->longestDuration($when),
            'p95' => $this->p95Duration($when),
            'p99' => $this->p99Duration($when),
            'groups' => $this->groups($when),
        ];
    }

    public function headline(): string
    {
        return 'events';
    }

    public function series(): array
    {
        return ['total' => $this->events()];
    }

    public function groupName(): array
    {
        return ['query', 'connection'];
    }

    public function eventTable(): string
    {
        return 'query_events AS r';
    }

    public function eventColumns(): array
    {
        return ['time' => 'r.timestamp', 'connection' => 'r.connection', 'duration' => 'r.duration', 'execution' => 'r.execution_id'];
    }

    public function isRunByOther(): bool
    {
        return true;
    }
}
