<?php

declare(strict_types=1);

namespace App\Actions\Activities\Charts;

use App\Concerns\Charts\IsChart;
use App\Models\RequestEvent;

final class RequestChartsAction
{
    use IsChart;

    public function __construct()
    {
        $this->setModel(RequestEvent::class);
        $this->setChartConfig([
            [
                'type' => 'chart',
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
                'type' => 'chart',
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
        ]);
    }

    public function handle(?string $identifier = null, array $filters = []): array
    {
        $aggregations = [
            ...$this->statusCodeAggregations(),
            'duration' => ['AVG', 'MAX', 'SUM'],
        ];

        if ($identifier !== null && $identifier !== '' && $identifier !== '0') {
            $filters['identifier'] = $identifier;
        }

        return $this->prepareChartData(
            $aggregations,
            $filters
        );
    }
}
