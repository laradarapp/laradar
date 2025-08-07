<?php

namespace App\Actions\Analytics\Activities;

use App\Models\QueryEvent;
use App\Models\RequestEvent;
use App\Services\EventAnalyticsService;

class RequestAnalyticsAction
{
    public function __construct(
        public GenericAnalyticsAction $analyticsAction,
    ) {}

    private array $chartData = [
        [
            'chartType' => 'bar',
            'series' => ['2xx_count', '4xx_count', '5xx_count'],
            'seriesTitles' => ['1/2/3xx', '4xx', '5xx'],
            'seriesTypes' => ['number', 'number', 'number'],
            'subHeaders' => ['2xx_count', '4xx_count', '5xx_count'],
            'subHeaderTitles' => ['1/2/3xx', '4xx', '5xx'],
            'subHeaderTypes' => ['number', 'number', 'number'],
            'colors' => ['rgb(16, 185, 129)', 'rgb(232,149,71)', 'rgb(220, 53, 69)'],
            'headerTitle' => 'Requests',
            'headerValue' => 'total_count',
            'headerType' => 'number',
        ],
        [
            'chartType' => 'line',
            'series' => ['avg_duration', 'max_duration'],
            'seriesTitles' => ['Average', 'Max'],
            'seriesTypes' => ['duration', 'duration'],
            'subHeaders' => ['avg_duration', 'max_duration'],
            'subHeaderTitles' => ['Avg', 'Max'],
            'subHeaderTypes' => ['duration', 'duration'],
            'colors' => ['rgb(16, 185, 129)', 'rgb(220, 53, 69)'],
            'headerTitle' => 'Duration',
            'headerValue' => 'sum_duration',
            'headerType' => 'duration',
        ],
    ];

    public function handle(string $identifier = null, array $filters = []): array
    {
        $statusCodes = [
            "2xx" => "status_code >= 100 AND status_code <= 399",
            "4xx" => "status_code >= 400 AND status_code <= 499",
            "5xx" => "status_code >= 500 AND status_code <= 999"
        ];

        $aggregations = ['duration' => ['AVG', 'MAX', 'SUM']];
        foreach ($statusCodes as $status => $when) {
            $aggregations[] = [
                'case' => [
                    'type' => 'SUM',
                    'alias' => $status . '_count',
                    'conditions' => [
                        ['when' => $when, 'then' => 1],
                    ],
                    'else' => 0
                ]
            ];
        }

        if ($identifier) {
            $filters['identifier'] = $identifier;
        }

        return [
            ...$this->analyticsAction->handle(
                RequestEvent::class,
                $aggregations,
                $filters
            ),
            'config' => $this->chartData,
        ];
    }
}
