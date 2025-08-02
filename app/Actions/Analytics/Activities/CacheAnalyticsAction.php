<?php

namespace App\Actions\Analytics\Activities;

use App\Models\CacheEvent;
use App\Services\EventAnalyticsService;

class CacheAnalyticsAction
{
    public function __construct(
        public EventAnalyticsService $analyticsService,
    ) {}

    public function handle(int $environmentId): array
    {
        $cases = ["hit", "miss", "delete", "write"];

        $aggregations = [];
        foreach ($cases as $case) {
            $aggregations[] = [
                'case' => [
                    'type' => 'SUM',
                    'alias' => $case . '_count',
                    'conditions' => [
                        ['when' => "type = '$case'", 'then' => 1],
                    ],
                    'else' => 0
                ]
            ];
        }

        $filters = ['environment_id' => $environmentId];

        $timeSeries = $this->analyticsService->getTimeSeries(
            CacheEvent::class,
            $aggregations,
            $filters
        );

        $summary = $this->analyticsService->getSummaryStats(
            CacheEvent::class,
            $aggregations,
            $filters
        );

        return [
            "time_series" => $timeSeries,
            "summary" => $summary,
        ];
    }
}
