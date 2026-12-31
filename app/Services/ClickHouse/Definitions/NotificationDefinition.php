<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Sent notifications by class and channel.
 */
final readonly class NotificationDefinition extends EventDefinition implements HasGroupPage
{
    public function source(): string
    {
        return 'notification';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'notification' AS source,
                group_hash,
                '' AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([class, toString(channel)]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen
            FROM notification_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            'notification' => 'any(r.labels)[1]',
            'channel' => 'any(r.labels)[2]',
            'sent' => $this->events(),
            'average' => $this->averageDuration(),
            'p95' => $this->p95Duration(),
            'last_sent' => 'max(r.last_seen)',
        ];
    }

    public function sorts(): array
    {
        return ['notification', 'channel', 'sent', 'average', 'p95', 'last_sent'];
    }

    public function defaultSort(): string
    {
        return 'sent';
    }

    public function searched(): array
    {
        return ['notification', 'channel'];
    }

    public function figures(string $when): array
    {
        return [
            'events' => $this->events($when),
            'groups' => $this->groups($when),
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
        return ['sent' => $this->events()];
    }

    public function groupName(): array
    {
        return ['notification', 'channel'];
    }

    public function eventTable(): string
    {
        return 'notification_events AS r';
    }

    public function eventColumns(): array
    {
        return ['time' => 'r.timestamp', 'duration' => 'r.duration', 'execution' => 'r.execution_id'];
    }

    public function isRunByOther(): bool
    {
        return true;
    }
}
