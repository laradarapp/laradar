<?php

namespace App\Actions\Analytics\Activities;

use App\Models\CacheEvent;
use App\Models\OutgoingRequestEvent;
use App\Services\EventAnalyticsService;

class OutgoingRequestAnalyticsAction
{
    public function __construct(
        public EventAnalyticsService $analyticsService,
    ) {}

    public function handle(int $environmentId, string $identifier = null): array
    {
        $statusCodes = [
            "2xx" => [
                "min" => "100",
                "max" => "399"
            ],
            "4xx" => [
                "min" => "400",
                "max" => "499"
            ],
            "5xx" => [
                "min" => "500",
                "max" => "999"
            ]
        ];

        $aggregations = ['duration' => ['AVG', 'MAX', 'SUM']];;
        foreach ($statusCodes as $status => $config) {
            $aggregations[] = [
                'case' => [
                    'type' => 'SUM',
                    'alias' => $status . '_count',
                    'conditions' => [
                        ['when' => "status_code >= {$config['min']} AND status_code <= {$config['max']}", 'then' => 1],
                    ],
                    'else' => 0
                ]
            ];
        }

        $filters = ['environment_id' => $environmentId];

        if ($identifier) {
            $filters['identifier'] = $identifier;
        }

        $timeSeries = $this->analyticsService->getTimeSeries(
            OutgoingRequestEvent::class,
            $aggregations,
            $filters
        );

        $summary = $this->analyticsService->getSummaryStats(
            OutgoingRequestEvent::class,
            $aggregations,
            $filters
        );

        return [
            "time_series" => $timeSeries,
            "summary" => $summary,
        ];
    }
}
