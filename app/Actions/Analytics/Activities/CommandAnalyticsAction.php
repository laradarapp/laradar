<?php

namespace App\Actions\Analytics\Activities;

use App\Models\CommandEvent;

class CommandAnalyticsAction
{
    public function __construct(
        public GenericAnalyticsAction $analyticsAction,
    ) {}

    private array $chartData = [
        [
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
            'chartType' => 'bar',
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
    ];

    public function handle(?string $identifier = null, array $filters = []): array
    {
        $aggregations = ['duration' => ['AVG', 'SUM']];
        $aggregations[] = $this->buildCaseStatement('success', 'command_events.exit_code = 0');
        $aggregations[] = $this->buildCaseStatement('failed', 'command_events.exit_code > 0');

        if ($identifier) {
            $filters['identifier'] = $identifier;
        }

        return [
            ...$this->analyticsAction->handle(
                CommandEvent::class,
                $aggregations,
                $filters,
            ),
            'config' => $this->chartData
        ];
    }

    public function buildCaseStatement(string $name, string $when): array
    {
        return [
            'case' => [
                'type' => 'SUM',
                'alias' => $name . '_count',
                'conditions' => [
                    ['when' => $when, 'then' => 1],
                ],
                'else' => 0
            ]
        ];
    }
}
