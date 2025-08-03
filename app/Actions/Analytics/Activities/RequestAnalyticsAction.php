<?php

namespace App\Actions\Analytics\Activities;

use App\Models\QueryEvent;
use App\Models\RequestEvent;
use App\Services\EventAnalyticsService;

class RequestAnalyticsAction
{
    public function __construct(
        public EventAnalyticsService $analyticsService,
    ) {}

    public function handle(int $environmentId, string $identifier = null): array
    {
        $filters = ['environment_id' => $environmentId];
        $aggregations = ['duration' => ['AVG', 'MAX', 'SUM']];
        if ($identifier) {
            $filters['identifier'] = $identifier;
        }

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

        $timeSeries = $this->analyticsService->getTimeSeries(
            RequestEvent::class,
            $aggregations,
            $filters
        );

        $summary = $this->analyticsService->getSummaryStats(
            RequestEvent::class,
            $aggregations,
            $filters
        );

        return [
            "time_series" => $timeSeries,
            "summary" => $summary,
        ];
    }
}
