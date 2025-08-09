<?php

declare(strict_types=1);

namespace App\Actions\Activities\Charts;

use App\Actions\Analytics\Activities\GenericAnalyticsAction;
use App\Models\CacheEvent;

final class CacheChartsAction
{
    private array $chartData = [
        [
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
    ];

    public function __construct(
        public GenericAnalyticsAction $analyticsAction,
    ) {}

    public function handle(array $filters = []): array
    {
        $aggregations = [];
        foreach (['hit', 'miss', 'delete', 'write'] as $case) {
            $aggregations[] = $this->buildCaseStatement('type', $case);
        }

        return [
            ...$this->analyticsAction->handle(
                CacheEvent::class,
                $aggregations,
                $filters,
            ),
            'config' => $this->chartData,
        ];
    }

    public function buildCaseStatement(string $field, string $value): array
    {
        return [
            'case' => [
                'type' => 'SUM',
                'alias' => $value.'_count',
                'conditions' => [
                    ['when' => "$field = '$value'", 'then' => 1],
                ],
                'else' => 0,
            ],
        ];
    }
}
