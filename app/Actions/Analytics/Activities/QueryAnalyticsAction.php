<?php

namespace App\Actions\Analytics\Activities;

use App\Models\Environment;
use App\Models\QueryEvent;
use App\Services\EventAnalyticsService;

class QueryAnalyticsAction
{
    public function __construct(
        public EventAnalyticsService $analyticsService,
    ) {}

    public function handle(int $environmentId)
    {
        $aggregations = ['duration' => ['AVG', 'MIN', 'MAX', 'SUM']];
        $filters = ['environment_id' => $environmentId];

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
