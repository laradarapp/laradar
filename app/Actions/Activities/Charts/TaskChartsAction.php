<?php

declare(strict_types=1);

namespace App\Actions\Activities\Charts;

use App\Concerns\Charts\IsChart;
use App\Models\ScheduledTaskEvent;

final class TaskChartsAction
{
    use IsChart;

    public function __construct()
    {
        $this->setModel(ScheduledTaskEvent::class);
        $this->setChartConfig([
            [
                'type' => 'chart',
                'chartType' => 'bar',
                'series' => ['failed_count', 'processed_count', 'skipped_count'],
                'seriesTitles' => ['Failed', 'Processed', 'Skipped'],
                'seriesTypes' => ['number', 'number', 'number'],
                'subHeaders' => ['failed_count', 'processed_count', 'skipped_count'],
                'subHeaderTitles' => ['Failed', 'Processed', 'Skipped'],
                'subHeaderTypes' => ['number', 'number', 'number'],
                'colors' => ['rgb(220, 53, 69)', 'rgb(16, 185, 129)', 'rgb(232,149,71)'],
                'headerTitle' => 'Attempts',
                'headerValue' => 'total_count',
                'headerType' => 'number',
            ],
            [
                'type' => 'chart',
                'chartType' => 'line',
                'series' => ['avg_duration'],
                'seriesTitles' => ['Average'],
                'seriesTypes' => ['duration'],
                'subHeaders' => ['avg_duration'],
                'subHeaderTitles' => ['Avg'],
                'subHeaderTypes' => ['duration'],
                'colors' => ['rgb(16, 185, 129)'],
                'headerTitle' => 'Duration',
                'headerValue' => 'sum_duration',
                'headerType' => 'duration',
            ],
        ]);
    }

    public function handle(?string $identifier = null, array $filters = []): array
    {
        $aggregations = [
            'duration' => ['AVG', 'SUM'],
            $this->buildCaseStatement('failed', "status = 'failed'"),
            $this->buildCaseStatement('processed', "status = 'processed'"),
            $this->buildCaseStatement('skipped', "status = 'skipped'"),
        ];

        if ($identifier !== null && $identifier !== '' && $identifier !== '0') {
            $filters['identifier'] = $identifier;
        }

        return $this->prepareChartData($aggregations, $filters);
    }
}
