<?php

declare(strict_types=1);

namespace App\Actions\Activities\Charts;

use App\Concerns\Charts\IsChart;
use App\Models\RequestEvent;
use App\Models\UserEvent;
use Illuminate\Support\Collection;

final class UserChartsAction
{
    use IsChart;

    public function __construct()
    {
        $this->setModel(UserEvent::class);
        $this->setChartConfig([
            [
                'type' => 'chart',
                'chartType' => 'bar',
                'series' => ['unique_users'],
                'seriesTitles' => ['Unique Users'],
                'seriesTypes' => ['number'],
                'subHeaders' => [],
                'subHeaderTitles' => [],
                'subHeaderTypes' => [],
                'colors' => ['rgb(16, 185, 129)'],
                'headerTitle' => 'Authenticated Users',
                'headerValue' => 'total_unique_users',
                'headerType' => 'number',
            ],
            [
                'type' => 'chart',
                'chartType' => 'bar',
                'series' => ['authenticated_count', 'unauthenticated_count'],
                'seriesTitles' => ['Authenticated', 'Guest'],
                'seriesTypes' => ['number', 'number'],
                'subHeaders' => ['authenticated_count', 'unauthenticated_count'],
                'subHeaderTitles' => ['Authenticated', 'Guest'],
                'subHeaderTypes' => ['number', 'number'],
                'colors' => ['rgb(16, 185, 129)', 'rgb(255, 191, 0)'],
                'headerTitle' => 'Requests',
                'headerValue' => 'total_requests',
                'headerType' => 'number',
            ],
        ]);
    }

    public function handle(?string $identifier = null, array $filters = []): array
    {
        if ($identifier !== null && $identifier !== '' && $identifier !== '0') {
            $filters['identifier'] = $identifier;
        }

        $uniqueUsersAggregations = [
            'unique_users' => [
                'raw' => 'COUNT(DISTINCT user_id) as unique_users',
            ],
        ];

        $userEventsData = $this->prepareChartData($uniqueUsersAggregations, $filters);
        $userEventsData['summary']['total_unique_users'] = $userEventsData['summary']['unique_users'] ?? 0;

        $this->setModel(RequestEvent::class);
        $authAggregations = [
            'authenticated' => [
                'case' => [
                    'type' => 'SUM',
                    'alias' => 'authenticated_count',
                    'conditions' => [
                        ['when' => "user != ''", 'then' => 1],
                    ],
                    'else' => 0,
                ],
            ],
            'unauthenticated' => [
                'case' => [
                    'type' => 'SUM',
                    'alias' => 'unauthenticated_count',
                    'conditions' => [
                        ['when' => "user = ''", 'then' => 1],
                    ],
                    'else' => 0,
                ],
            ],
        ];

        $requestEventsData = $this->prepareChartData($authAggregations, $filters);
        $requestEventsData['summary']['total_requests'] =
            ($requestEventsData['summary']['authenticated_count'] ?? 0) +
            ($requestEventsData['summary']['unauthenticated_count'] ?? 0);

        return [
            'config' => $this->chartConfig,
            'time_series' => $this->mergeTimeSeries(
                $userEventsData['time_series'],
                $requestEventsData['time_series']
            ),
            'summary' => array_merge(
                $userEventsData['summary'],
                $requestEventsData['summary']
            ),
        ];
    }

    private function mergeTimeSeries($series1, $series2): Collection
    {
        $merged = collect();
        $series2ByTimestamp = $series2->keyBy('timestamp');

        foreach ($series1 as $item1) {
            $timestamp = $item1['timestamp'];
            $item2 = $series2ByTimestamp->get($timestamp);

            if ($item2) {
                $merged->push(array_merge($item1, $item2));
            } else {
                $merged->push(array_merge($item1, [
                    'authenticated_count' => 0,
                    'unauthenticated_count' => 0,
                ]));
            }
        }

        return $merged;
    }
}
