<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Cache operations by key.
 */
final readonly class CacheDefinition extends EventDefinition implements HasGroupPage
{
    private const string HIT = "r.outcome = 'hit'";

    private const string MISS = "r.outcome = 'miss'";

    private const string READ = "r.outcome IN ('hit', 'miss')";

    private const string WRITE = "r.outcome = 'write'";

    private const string DELETE = "r.outcome = 'delete'";

    public function source(): string
    {
        return 'cache_event';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'cache_event' AS source,
                group_hash,
                event AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([key]) AS labels,
                count() AS events,
                max(timestamp) AS last_seen
            FROM cache_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            'key' => 'any(r.labels)[1]',
            'hits' => $this->events(self::HIT),
            'misses' => $this->events(self::MISS),
            // Null without reads, because there is nothing to have a share of.
            'hit_rate' => "{$this->events(self::HIT)} / nullIf({$this->events(self::READ)}, 0)",
            'writes' => $this->events(self::WRITE),
            'deletes' => $this->events(self::DELETE),
            'failures' => $this->events("r.outcome IN ('write_failed', 'delete_failed')"),
        ];
    }

    public function sorts(): array
    {
        return ['key', 'hits', 'misses', 'hit_rate', 'writes', 'deletes', 'failures'];
    }

    public function defaultSort(): string
    {
        return 'hits';
    }

    public function searched(): array
    {
        return ['key'];
    }

    public function figures(string $when): array
    {
        return [
            'events' => $this->events($when),
            'reads' => $this->events(self::READ." AND {$when}"),
            'hits' => $this->events(self::HIT." AND {$when}"),
            'misses' => $this->events(self::MISS." AND {$when}"),
            'writes' => $this->events(self::WRITE." AND {$when}"),
            'deletes' => $this->events(self::DELETE." AND {$when}"),
            'groups' => $this->groups($when),
        ];
    }

    public function headline(): string
    {
        return 'reads';
    }

    public function series(): array
    {
        return ['hits' => $this->events(self::HIT), 'misses' => $this->events(self::MISS)];
    }

    public function groupName(): array
    {
        return ['key'];
    }

    public function eventTable(): string
    {
        return 'cache_events AS r';
    }

    public function eventColumns(): array
    {
        return ['time' => 'r.timestamp', 'event' => 'r.event', 'execution' => 'r.execution_id'];
    }

    public function isRunByOther(): bool
    {
        return true;
    }
}
