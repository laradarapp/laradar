<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Sent mail by mailable. The class is empty for mail that was sent without one.
 */
final readonly class MailDefinition extends EventDefinition implements HasGroupPage
{
    public function source(): string
    {
        return 'mail';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'mail' AS source,
                group_hash,
                '' AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([class]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen
            FROM mail_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            'mailable' => 'any(r.labels)[1]',
            'sent' => $this->events(),
            'average' => $this->averageDuration(),
            'p95' => $this->p95Duration(),
            'last_sent' => 'max(r.last_seen)',
        ];
    }

    public function sorts(): array
    {
        return ['mailable', 'sent', 'average', 'p95', 'last_sent'];
    }

    public function defaultSort(): string
    {
        return 'sent';
    }

    public function searched(): array
    {
        return ['mailable'];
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
        return ['mailable'];
    }

    public function eventTable(): string
    {
        return 'mail_events AS r';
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
