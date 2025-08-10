<?php

declare(strict_types=1);

namespace App\Actions\Activities\Charts;

use App\Concerns\Charts\IsChart;
use App\Models\ExceptionEvent;

final class ExceptionChartsAction
{
    use IsChart;

    public function __construct()
    {
        $this->setModel(ExceptionEvent::class);
        $this->setChartConfig([
            [
                'type' => 'chart',
                'chartType' => 'bar',
                'series' => ['handled_count', 'unhandled_count'],
                'seriesTitles' => ['Handled', 'Unhandled'],
                'seriesTypes' => ['number', 'number'],
                'subHeaders' => ['handled_count', 'unhandled_count'],
                'subHeaderTitles' => ['Handled', 'Unhandled'],
                'subHeaderTypes' => ['number', 'number'],
                'colors' => ['rgb(16, 185, 129)', 'rgb(220, 53, 69)'],
                'headerTitle' => 'Exceptions',
                'headerValue' => 'total_count',
                'headerType' => 'number',
            ],
            [
                'type' => 'chart',
                'chartType' => 'bar',
                'series' => ['guests_count', 'users_count'],
                'seriesTitles' => ['Guests', 'Users'],
                'seriesTypes' => ['number', 'number'],
                'subHeaders' => ['guests_count', 'users_count'],
                'subHeaderTitles' => ['Guests', 'Users'],
                'subHeaderTypes' => ['number', 'number'],
                'colors' => ['rgb(255, 191, 0)', 'rgb(220, 53, 69)'],
                'headerTitle' => 'User Exceptions',
                'headerValue' => 'users_count',
                'headerType' => 'number',
            ],
        ]);
    }

    public function handle(?string $identifier = null, array $filters = []): array
    {
        $aggregates = [
            $this->buildCaseStatement('handled', 'handled = 1'),
            $this->buildCaseStatement('unhandled', 'handled = 0'),
            $this->buildCaseStatement('users', "user != ''"),
            $this->buildCaseStatement('guests', "user = ''"),
        ];

        if ($identifier !== null && $identifier !== '' && $identifier !== '0') {
            $filters['identifier'] = $identifier;
        }

        return $this->prepareChartData($aggregates, $filters);
    }
}
