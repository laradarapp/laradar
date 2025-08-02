<?php

declare(strict_types=1);

namespace App\Actions\Activities\QueryEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\Environment;
use App\Models\QueryEvent;
use DB;

final class GetPaginatedQueryDataAction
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
            'sql' => 'event_groupings.value_1',
            'connection' => 'event_groupings.value_2',
            'count' => 'count',
            'total_duration' => 'total_duration',
            'avg_duration' => 'avg_duration',
            'min_duration' => 'min_duration',
            'max_duration' => 'max_duration',
        ];

        $sortBy = $sortBy ?? 'sql';
        $sortDir = $sortDir ?? 'ASC';
        $orderColumn = $validOrderByColumns[$sortBy] ?? $validOrderByColumns['sql'];
        $sortDirection = $sortDir === 'ASC' ? 'ASC' : 'DESC';

        $paginator = QueryEvent::query()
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
            ->where('query_events.environment_id', $environment->id)
            ->where('event_groupings.type', 'query')
            ->whereBetween('query_events.timestamp', [$startDate->format('U.u'), $endDate->format('U.u')])
            ->groupBy('query_events.identifier', 'event_groupings.value_1', 'event_groupings.value_2')
            ->orderBy($orderColumn, $sortDirection)
            ->paginate($perPage)
            ->withQueryString();

        return [
            'data' => $paginator,
            'sort' => [
                'column' => $sortBy,
                'direction' => $sortDirection,
            ],
        ];
    }
}
