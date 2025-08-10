<?php

declare(strict_types=1);

namespace App\Actions\Activities\Charts;

use App\Concerns\Charts\IsChart;
use App\Models\QueryEvent;

final class QueryChartsAction
{
    use IsChart;

    public function __construct()
    {
        $this->setModel(QueryEvent::class);
        $this->setChartConfig([
            [
                'type' => 'chart',
                'chartType' => 'bar',
                'series' => ['count'],
                'seriesTitles' => ['Count'],
                'seriesTypes' => ['number'],
                'subHeaders' => [],
                'subHeaderTitles' => [],
                'subHeaderTypes' => [],
                'colors' => ['rgb(16, 185, 129)'],
                'headerTitle' => 'Queries',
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
        $aggregations = ['duration' => ['AVG', 'MIN', 'MAX', 'SUM']];
        if ($identifier !== null && $identifier !== '' && $identifier !== '0') {
            $filters['identifier'] = $identifier;
        }

        return $this->prepareChartData($aggregations, $filters);
    }
}
