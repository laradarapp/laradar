<?php

namespace App\Actions\Analytics\Activities;

use App\Services\EventAnalyticsService;

class GenericAnalyticsAction
{
    public function __construct(
        public EventAnalyticsService $analyticsService,
    ) { }

    public function handle(string $model, $aggregations = [], $filters = []): array
    {
        return [
            "time_series" =>
                $this->analyticsService->getTimeSeries(
                    $model,
                    $aggregations,
                    $filters
                ),
            "summary" =>
                $this->analyticsService->getSummaryStats(
                    $model,
                    $aggregations,
                    $filters
                ),
        ];
    }
}
