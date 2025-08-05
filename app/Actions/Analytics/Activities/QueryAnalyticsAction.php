<?php

namespace App\Actions\Analytics\Activities;

use App\Models\QueryEvent;

class QueryAnalyticsAction
{
    public function __construct(
        public GenericAnalyticsAction $analyticsAction,
    ) {}

    public function handle(string $identifier = null, array $filters = []): array
    {
        $aggregations = ['duration' => ['AVG', 'MIN', 'MAX', 'SUM']];
        if ($identifier) {
            $filters['identifier'] = $identifier;
        }

        return $this->analyticsAction->handle(
            QueryEvent::class,
            $aggregations,
            $filters
        );
    }
}
