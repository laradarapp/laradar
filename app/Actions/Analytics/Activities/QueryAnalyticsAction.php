<?php

namespace App\Actions\Analytics\Activities;

use App\Models\QueryEvent;

class QueryAnalyticsAction
{
    public function __construct(
        public GenericAnalyticsAction $analyticsAction,
    ) {}

    private array $chartData = [
        [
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
        $aggregations = ['duration' => ['AVG', 'MIN', 'MAX', 'SUM']];
        if ($identifier) {
            $filters['identifier'] = $identifier;
        }

        return [
            ...$this->analyticsAction->handle(
                QueryEvent::class,
                $aggregations,
                $filters
            ),
            'config' => $this->chartData
        ];
    }
}
