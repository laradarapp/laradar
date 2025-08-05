<?php

declare(strict_types=1);

namespace App\Actions\Activities\QueryEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\QueryEvent;
use DB;

final class GetPaginatedQueryDataAction
{
    public function __construct(
        public GetReportingPeriodAction $datesAction,
    ) {}

    public function handle(?string $sortBy = null, ?string $sortDir = null, ?string $search = null, int $perPage = 10): array
    {
        $sortBy = $sortBy ?? 'sql';
        $sortDir = $sortDir ?? 'ASC';

        $query = QueryEvent::query()
            ->join('event_groupings', 'query_events.identifier', '=', 'event_groupings.identifier')
            ->select(
                'query_events.identifier as identifier',
                'event_groupings.value_1 as sql',
                'event_groupings.value_2 as connection',
                DB::raw('COUNT(query_events.identifier) as count'),
                DB::raw('CAST(SUM(query_events.duration) AS UNSIGNED) as total_duration'),
                DB::raw('CEIL(AVG(query_events.duration)) as avg_duration'),
                DB::raw('MIN(query_events.duration) as min_duration'),
                DB::raw('MAX(query_events.duration) as max_duration'),
            )
            ->whereCurrentEnvironment()
            ->betweenAnalyticsDates()
            ->where('event_groupings.type', 'query');

        if ($search) {
            $query->whereLike('event_groupings.value_1', "%$search%");
        }

        $results = $query
            ->groupBy('query_events.identifier', 'event_groupings.value_1', 'event_groupings.value_2')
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
