<?php

declare(strict_types=1);

namespace App\Actions\Analytics\Activities;

use App\Services\EventAnalyticsService;

final class GenericAnalyticsAction
{
    public function __construct(
        public EventAnalyticsService $analyticsService,
    ) {}

    public function handle(string $model, array $aggregations = [], array $filters = []): array
    {
        return [
            'time_series' => $this->analyticsService->getTimeSeries(
                $model,
                $aggregations,
                $filters
            ),
            'summary' => $this->analyticsService->getSummaryStats(
                $model,
                $aggregations,
                $filters
            ),
        ];
    }
}
