<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;

final readonly class ListRecentRequestsAction
{
    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * A ClickHouse failure is deliberately not caught: an empty list would read as "no traffic".
     *
     * @return list<array<string, mixed>>
     */
    public function __invoke(EventScope $scope): array
    {
        return $this->clickHouse->select(
            $scope,
            'request_events',
            ['timestamp', 'execution_id', 'method', 'path', 'status', 'duration'],
            'ORDER BY timestamp DESC, execution_id LIMIT 100',
        );
    }
}
