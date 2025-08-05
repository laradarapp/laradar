<?php

namespace App\Actions\Activities\RequestEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\CacheEvent;
use App\Models\Environment;
use App\Models\OutgoingRequestEvent;
use App\Models\RequestEvent;
use DB;

class GetPaginatedRoutesAction
{
    public function __construct(
        public GetReportingPeriodAction $datesAction,
    ) {}

    public function handle(?string $sortBy = null, ?string $search = null, ?string $sortDir = null, int $perPage = 10): array
    {
        $sortBy = $sortBy ?? 'route';
        $sortDir = $sortDir ?? 'ASC';

        $query = RequestEvent::query()
            ->join('event_groupings', 'request_events.identifier', '=', 'event_groupings.identifier')
            ->select(
                'request_events.identifier as identifier',
                'event_groupings.value_1 as method',
                'event_groupings.value_2 as route',
                DB::raw('COUNT(request_events.identifier) as total_count'),
                DB::raw('SUM(CASE WHEN request_events.status_code BETWEEN 100 AND 399 THEN 1 ELSE 0 END) as twos'),
                DB::raw('SUM(CASE WHEN request_events.status_code BETWEEN 400 AND 499 THEN 1 ELSE 0 END) as fours'),
                DB::raw('SUM(CASE WHEN request_events.status_code BETWEEN 500 AND 999 THEN 1 ELSE 0 END) as fives'),
                DB::raw('CEIL(AVG(duration)) as avg_duration'),
                DB::raw('MAX(duration) as max_duration'),
                DB::raw('MIN(duration) as min_duration'),
            )
            ->where('event_groupings.type', 'request')
            ->whereCurrentEnvironment()
            ->betweenAnalyticsDates();

        if ($search) {
            $query->whereLike('event_groupings.value_2', "%$search%");
        }

        $results = $query
            ->groupBy('request_events.identifier', 'event_groupings.value_1', 'event_groupings.value_2')
            ->orderBy($sortBy, $sortDir)
            ->paginate($perPage)
            ->withQueryString();


        return [
            'data' => $results,
            'sort' => [
                'column' => $sortBy,
                'direction' => $sortDir,
            ],
        ];
    }
}
