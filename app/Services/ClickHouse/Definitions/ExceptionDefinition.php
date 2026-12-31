<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * Exceptions by class and location.
 */
final readonly class ExceptionDefinition extends EventDefinition implements HasGroupPage
{
    private const string HANDLED = "r.outcome = 'handled'";

    private const string UNHANDLED = "r.outcome = 'unhandled'";

    public function source(): string
    {
        return 'exception';
    }

    public function projection(): string
    {
        return <<<'SQL'
            SELECT
                environment_uuid,
                'exception' AS source,
                group_hash,
                if(handled = 1, 'handled', 'unhandled') AS outcome,
                toStartOfMinute(timestamp) AS bucket,
                any([class, concat(file, ':', toString(line))]) AS labels,
                count() AS events,
                max(timestamp) AS last_seen,
                uniqStateIf(user, user != '') AS unique_users,
                max((timestamp, message)) AS latest_message
            FROM exception_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL;
    }

    public function columns(): array
    {
        return [
            'exception' => 'any(r.labels)[1]',
            'message' => 'tupleElement(max(r.latest_message), 2)',
            'location' => 'any(r.labels)[2]',
            'unhandled' => $this->events(self::UNHANDLED),
            'total' => $this->events(),
            'users' => $this->users(),
            'last_seen' => 'max(r.last_seen)',
        ];
    }

    public function sorts(): array
    {
        return ['exception', 'location', 'total', 'users', 'last_seen'];
    }

    public function defaultSort(): string
    {
        return 'total';
    }

    public function searched(): array
    {
        return ['exception', 'message'];
    }

    public function figures(string $when): array
    {
        return [
            'events' => $this->events($when),
            'groups' => $this->groups($when),
            'unhandled' => $this->events(self::UNHANDLED." AND {$when}"),
            'unhandled_groups' => $this->groups(self::UNHANDLED." AND {$when}"),
            'handled' => $this->events(self::HANDLED." AND {$when}"),
            'users' => $this->users($when),
        ];
    }

    public function headline(): string
    {
        return 'events';
    }

    public function series(): array
    {
        return ['handled' => $this->events(self::HANDLED), 'unhandled' => $this->events(self::UNHANDLED)];
    }

    public function groupName(): array
    {
        return ['exception', 'location'];
    }

    public function eventTable(): string
    {
        return 'exception_events AS r';
    }

    public function eventColumns(): array
    {
        return [
            'time' => 'r.timestamp', 'message' => 'r.message', 'handled' => 'r.handled', 'user' => 'r.user', 'execution' => 'r.execution_id',
        ];
    }

    public function isRunByOther(): bool
    {
        return true;
    }
}
