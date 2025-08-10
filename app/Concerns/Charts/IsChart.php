<?php

declare(strict_types=1);

namespace App\Concerns\Charts;

use App\Services\EventAnalyticsService;

trait IsChart
{
    private string $model;

    private array $chartConfig;

    public function setModel(string $model): void
    {
        $this->model = $model;
    }

    public function setChartConfig(array $config): void
    {
        $this->chartConfig = $config;
    }

    public function getChartConfig(): array
    {
        return $this->chartConfig;
    }

    public function prepareChartData($aggregations = [], $filters = []): array
    {
        /** @var EventAnalyticsService $analyticsService */
        $analyticsService = app(EventAnalyticsService::class);

        return [
            'config' => $this->chartConfig,
            'time_series' => $analyticsService->getTimeSeries(
                $this->model,
                $aggregations,
                $filters
            ),
            'summary' => $analyticsService->getSummaryStats(
                $this->model,
                $aggregations,
                $filters
            ),
        ];
    }

    public function statusCodeAggregations(string $attribute = 'status_code'): array
    {
        $statusCodes = [
            '2xx' => "$attribute >= 100 AND $attribute <= 399",
            '4xx' => "$attribute >= 400 AND $attribute <= 499",
            '5xx' => "$attribute >= 500 AND $attribute <= 999",
        ];

        $aggregations = [];
        foreach ($statusCodes as $status => $when) {
            $aggregations[] = $this->buildCaseStatement($status, $when);
        }

        return $aggregations;
    }

    public function buildCaseStatement(string $name, string $when): array
    {
        return [
            'case' => [
                'type' => 'SUM',
                'alias' => $name.'_count',
                'conditions' => [
                    ['when' => $when, 'then' => 1],
                ],
                'else' => 0,
            ],
        ];
    }
}
