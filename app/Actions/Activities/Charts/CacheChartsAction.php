<?php

declare(strict_types=1);

namespace App\Actions\Activities\Charts;

use App\Concerns\Charts\IsChart;
use App\Models\CacheEvent;

final class CacheChartsAction
{
    use IsChart;

    public function __construct()
    {
        $this->setModel(CacheEvent::class);
        $this->setChartConfig([
            [
                'type' => 'chart',
                'chartType' => 'bar',
                'series' => ['hit_count', 'miss_count', ['delete_count', 'write_count']],
                'seriesTitles' => ['Hits', 'Misses', 'Others'],
                'seriesTypes' => ['number', 'number', 'number'],
                'subHeaders' => ['hit_count', 'miss_count', ['write_count', 'delete_count']],
                'subHeaderTitles' => ['Hits', 'Misses', 'Others'],
                'subHeaderTypes' => ['number', 'number', 'number'],
                'colors' => ['rgb(16, 185, 129)', 'rgb(220, 53, 69)', 'rgb(174,174,174)'],
                'headerTitle' => 'Events',
                'headerValue' => 'total_count',
                'headerType' => 'number',
            ],
            [
                'type' => 'chart',
                'chartType' => 'bar',
                'series' => ['write_count', 'delete_count'],
                'seriesTitles' => ['Writes', 'Deletes'],
                'seriesTypes' => ['number', 'number'],
                'subHeaders' => ['write_count', 'delete_count'],
                'subHeaderTitles' => ['Writes', 'Deletes'],
                'subHeaderTypes' => ['number', 'number'],
                'colors' => ['rgb(25,58,224)', 'rgb(232,149,71)'],
                'headerTitle' => 'Failures',
                'headerValue' => ['delete_count', 'write_count'],
                'headerType' => 'number',
            ],
        ]);
    }

    public function handle(array $filters = []): array
    {
        $aggregations = [];
        foreach (['hit', 'miss', 'delete', 'write'] as $case) {
            $aggregations[] = $this->buildCaseStatement($case, "type = '$case'");
        }

        return $this->prepareChartData($aggregations, $filters);
    }
}
