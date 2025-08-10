<?php

declare(strict_types=1);

namespace App\Actions\Activities\Charts;

use App\Concerns\Charts\IsChart;
use App\Models\MailEvent;

final class NotificationChartsAction
{
    use IsChart;

    public function __construct()
    {
        $this->setModel(MailEvent::class);
        $this->setChartConfig([
            [
                'type' => 'chart',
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
        ];

        if ($identifier !== null && $identifier !== '' && $identifier !== '0') {
            $filters['identifier'] = $identifier;
        }

        return $this->prepareChartData($aggregations, $filters);
    }
}
