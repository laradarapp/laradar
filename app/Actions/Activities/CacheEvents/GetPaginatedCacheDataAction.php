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

    private array $columns = [
        ['key' => 'key', 'label' => 'Key', 'class' => 'w-[25%] xl:w-[30%] 2xl:w-[35%] truncate', 'sortable' => true],
        ['key' => 'percentage', 'label' => 'Hit %', 'class' => 'text-right'],
        ['key' => 'hits', 'label' => 'Hits', 'class' => 'text-right', 'type' => 'number', 'sortable' => true],
        ['key' => 'misses', 'label' => 'Misses', 'class' => 'text-right', 'type' => 'number', 'sortable' => true],
        ['key' => 'writes', 'label' => 'Writes', 'class' => 'text-right', 'type' => 'number', 'sortable' => true],
        ['key' => 'deletes', 'label' => 'Deletes', 'class' => 'text-right', 'type' => 'number', 'sortable' => true],
        ['key' => 'failures', 'label' => 'Failures', 'class' => 'text-right', 'type' => 'number', 'sortable' => true],
        ['key' => 'total_count', 'label' => 'Total', 'class' => 'text-right', 'type' => 'number', 'sortable' => true],
    ];

    public function handle(?string $sortBy = null, ?string $sortDir = null, ?string $search = null, int $perPage = 10): array
    {
        $sortBy = $sortBy ?? 'key';
        $sortDir = $sortDir ?? 'ASC';

        $query = CacheEvent::query()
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
            ->whereCurrentEnvironment()
            ->betweenAnalyticsDates()
            ->where('event_groupings.type', 'cache');

        if ($search) {
            $query->whereLike('event_groupings.value_1', "%$search%");
        }

        $results = $query
            ->groupBy('cache_events.identifier', 'event_groupings.value_1')
            ->orderBy($sortBy, $sortDir)
            ->paginate($perPage)
            ->withQueryString()
            ->through(function ($item) {
                $hits = intval($item->hits ?? 0);
                $misses = intval($item->misses ?? 0);
                $totalAttempts = $hits + $misses;

                if ($totalAttempts === 0) {
                    return "0%";
                }

                $item->percentage = round(($hits / $totalAttempts) * 100) . "%";

                return $item;
            });

        return [
            'data' => $results,
            'columns' => $this->columns,
            'sort' => [
                'column' => $sortBy,
                'direction' => $sortDir,
            ],
        ];
    }
}
