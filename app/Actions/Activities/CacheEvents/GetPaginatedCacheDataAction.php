<?php

declare(strict_types=1);

namespace App\Actions\Activities\CacheEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\CacheEvent;
use App\Models\Environment;
use DB;

final class GetPaginatedCacheDataAction
{
    public function __construct(
        public GetReportingPeriodAction $datesAction,
    ) {}

    public function handle(?string $sortBy = null, ?string $sortDir = null, int $perPage = 10): array
    {
        /** @var Environment $environment */
        $environment = app('current.environment');
        [$startDate, $endDate] = $this->datesAction->handle();

        $validOrderByColumns = [
            'key' => 'event_groupings.value_1',
            'total_count' => 'total_count',
            'hits' => 'hits',
            'misses' => 'misses',
            'writes' => 'writes',
            'deletes' => 'deletes',
            'failures' => 'failures',
        ];

        $sortBy = $sortBy ?? array_key_first($validOrderByColumns);
        $sortDir = $sortDir ?? 'ASC';
        $orderColumn = $validOrderByColumns[$sortBy] ?? $validOrderByColumns['sql'];
        $sortDirection = $sortDir === 'ASC' ? 'ASC' : 'DESC';

        $results = CacheEvent::query()
            ->join('event_groupings', 'cache_events.identifier', '=', 'event_groupings.identifier')
            ->select(
                'cache_events.identifier as identifier',
                'event_groupings.value_1 as key',
                DB::raw('COUNT(cache_events.identifier) as total_count'),
                DB::raw('SUM(CASE WHEN cache_events.type = "hit" THEN 1 ELSE 0 END) as hits'),
                DB::raw('SUM(CASE WHEN cache_events.type = "miss" THEN 1 ELSE 0 END) as misses'),
                DB::raw('SUM(CASE WHEN cache_events.type = "write" THEN 1 ELSE 0 END) as writes'),
                DB::raw('SUM(CASE WHEN cache_events.type = "delete" THEN 1 ELSE 0 END) as deletes'),
                DB::raw('SUM(CASE WHEN cache_events.type = "failure" THEN 1 ELSE 0 END) as failures'),
            )
            ->where('cache_events.environment_id', $environment->id)
            ->where('event_groupings.type', 'cache')
            ->whereBetween('cache_events.timestamp', [$startDate->format('U.u'), $endDate->format('U.u')])
            ->groupBy('cache_events.identifier', 'event_groupings.value_1')
            ->orderBy($orderColumn, $sortDirection)
            ->paginate($perPage)
            ->withQueryString();

        return [
            'data' => $results,
            'sort' => [
                'column' => $sortBy,
                'direction' => $sortDirection,
            ],
        ];
    }
}
