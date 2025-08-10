<?php

declare(strict_types=1);

namespace App\Actions\Activities\Charts;

use App\Concerns\Charts\IsChart;
use App\Models\CommandEvent;

final class CommandChartsAction
{
    use IsChart;

    public function __construct()
    {
        $this->setModel(CommandEvent::class);
        $this->setChartConfig([
            [
                'type' => 'chart',
                'chartType' => 'bar',
                'series' => ['success_count', 'failed_count'],
                'seriesTitles' => ['Successful', 'Unsuccessful'],
                'seriesTypes' => ['number', 'number'],
                'subHeaders' => ['success_count', 'failed_count'],
                'subHeaderTitles' => ['Successful', 'Unsuccessful'],
                'subHeaderTypes' => ['number', 'number'],
                'colors' => ['rgb(16, 185, 129)', 'rgb(220, 53, 69)'],
                'headerTitle' => 'Executions',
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
            $this->buildCaseStatement('success', 'command_events.exit_code = 0'),
            $this->buildCaseStatement('failed', 'command_events.exit_code > 0'),
        ];

        if ($identifier !== null && $identifier !== '' && $identifier !== '0') {
            $filters['identifier'] = $identifier;
        }

        return $this->prepareChartData($aggregations, $filters);
    }
}
