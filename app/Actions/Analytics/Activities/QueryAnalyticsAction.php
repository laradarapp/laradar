<?php

namespace App\Actions\Analytics\Activities;

use App\Models\QueryEvent;
use App\Services\EventAnalyticsService;

class QueryAnalyticsAction
{
    public function __construct(
        public EventAnalyticsService $analyticsService,
    ) {}

    public function handle(int $environmentId, string $identifier = null): array
    {
        $aggregations = ['duration' => ['AVG', 'MIN', 'MAX', 'SUM']];
        $filters = ['environment_id' => $environmentId];

        if ($identifier) {
            $filters['identifier'] = $identifier;
        }

        $timeSeries = $this->analyticsService->getTimeSeries(
            QueryEvent::class,
            $aggregations,
            $filters
        );

        $summary = $this->analyticsService->getSummaryStats(
            QueryEvent::class,
            $aggregations,
            $filters
        );

        return [
            "time_series" => $timeSeries,
            "summary" => $summary,
        ];
    }
}
