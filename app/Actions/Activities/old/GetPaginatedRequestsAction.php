<?php

declare(strict_types=1);

namespace App\Actions\Activities\old;

use App\Models\RequestEvent;
use App\Services\EventAnalyticsService;
use Carbon\Carbon;

final class GetPaginatedRequestsAction
{
    public function handle(string $identifier, ?string $sortBy = null, ?string $sortDir = null, ?string $filter = null, int $perPage = 10): array
    {
        $sortBy ??= 'date';
        $sortDir ??= 'DESC';

        $query = RequestEvent::query()
            ->select([
                'timestamp as date', 'identifier', 'method', 'url', 'status_code', 'duration',
            ])
            ->whereCurrentEnvironment()
            ->where('identifier', $identifier)
            ->whereBetweenAnalyticsDates()
            ->orderBy($sortBy, $sortDir);

        $filter = $filter !== null && $filter !== '' && $filter !== '0' ? mb_strtolower($filter) : 'all';
        if ($filter && $filter !== 'all') {
            match ($filter) {
                '2xx' => $query->whereBetween('status_code', [100, 399]),
                '4xx' => $query->whereBetween('status_code', [400, 499]),
                '5xx' => $query->whereBetween('status_code', [500, 599]),
                '>avg' => $query->where('duration', '>', $this->getAvgDuration($identifier))
            };
        }

        $results = $query
            ->paginate($perPage)
            ->withQueryString()
            ->through(function ($requestEvent) {
                $requestEvent->date = Carbon::createFromTimestamp($requestEvent->date)
                    ->toIso8601String();

                return $requestEvent;
            });

        return [
            'data' => $results,
            'sort' => [
                'column' => $sortBy,
                'direction' => $sortDir,
            ],
        ];
    }

    private function getAvgDuration(string $identifier): int
    {
        /** @var EventAnalyticsService $service */
        $service = app(EventAnalyticsService::class);
        $data = $service->getSummaryStats(
            model: RequestEvent::class,
            aggregations: ['duration' => ['AVG']],
            filters: ['identifier' => $identifier],
        );

        return (int) $data['avg_duration'] ?? 0;
    }
}
