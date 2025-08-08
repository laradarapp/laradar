<?php

namespace App\Actions\Activities\Charts;

use App\Concerns\Charts\IsChart;
use App\Models\CommandEvent;
use App\Models\MailEvent;

class NotificationChartsAction
{
    use IsChart;

    public function __construct() {
        $this->setModel(MailEvent::class);
        $this->setChartConfig([
            [
                'chartType' => 'bar',
                'series' => ['count'],
                'seriesTitles' => ['Calls'],
                'seriesTypes' => ['number'],
                'subHeaders' => [],
                'subHeaderTitles' => [],
                'subHeaderTypes' => [],
                'colors' => ['rgb(16, 185, 129)', 'rgb(220, 53, 69)'],
                'headerTitle' => 'Notifications',
                'headerValue' => 'total_count',
                'headerType' => 'number',
            ],
            [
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
        ];

        if ($identifier) {
            $filters['identifier'] = $identifier;
        }

        return $this->prepareChartData($aggregations, $filters);
    }
}
