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

    private array $columns = [
        ['key' => 'sql', 'label' => 'SQL', 'class' => 'text-xs truncate', 'expand' => true, 'sortable' => true],
        ['key' => 'connection', 'label' => 'Connection', 'class' => 'w-34 whitespace-nowrap text-right hidden lg:table-cell', 'sortable' => true],
        ['key' => 'count', 'label' => 'Calls', 'class' => 'w-24 whitespace-nowrap text-right', 'type' => 'number', 'sortable' => true],
        ['key' => 'total_duration', 'label' => 'Total', 'class' => 'w-28 whitespace-nowrap text-right hidden xl:table-cell', 'type' => 'microseconds', 'sortable' => true],
        ['key' => 'avg_duration', 'label' => 'Avg', 'class' => 'w-28 whitespace-nowrap text-right', 'type' => 'microseconds', 'sortable' => true],
    ];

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
            'columns' => $this->columns,
            'sort' => [
                'column' => $sortBy,
                'direction' => $sortDir,
            ],
        ];
    }
}
