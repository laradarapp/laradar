<?php

namespace App\Actions\Activities\OutgoingEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\CacheEvent;
use App\Models\Environment;
use App\Models\OutgoingRequestEvent;
use DB;

class GetPaginatedOutgoingDataAction
{
    public function __construct(
        public GetReportingPeriodAction $datesAction,
    ) {}

    private array $columns = [
        ['key' => 'key', 'label' => 'Host', 'class' => 'w-[25%] xl:w-[30%] 2xl:w-[35%] truncate', 'sortable' => true],
        ['key' => 'twos', 'label' => '1/2/3XX', 'class' => 'text-right w-24', 'type' => 'number', 'sortable' => true],
        ['key' => 'fours', 'label' => '4XX', 'class' => 'text-right w-22', 'type' => 'number', 'sortable' => true],
        ['key' => 'fives', 'label' => '5XX', 'class' => 'text-right w-22', 'type' => 'number', 'sortable' => true],
        ['key' => 'total_count', 'label' => 'Total', 'class' => 'text-right w-22', 'type' => 'number', 'sortable' => true],
        ['key' => 'avg_duration', 'label' => 'Avg', 'class' => 'text-right w-28', 'type' => 'microseconds', 'sortable' => true],
        ['key' => 'max_duration', 'label' => 'Max', 'class' => 'text-right w-28', 'type' => 'microseconds', 'sortable' => true],
        ['key' => 'actions', 'label' => '', 'class' => 'whitespace-nowrap w-24'],
    ];

    public function handle(?string $sortBy = null, ?string $sortDir = null, ?string $search = null, int $perPage = 10): array
    {
        /** @var Environment $environment */
        $environment = app('current.environment');
        [$startDate, $endDate] = $this->datesAction->handle();

        $validOrderByColumns = [
            'key' => 'event_groupings.value_1',
            'total_count' => 'total_count',
            '2xx' => 'twos',
            '4xx' => 'fours',
            '5xx' => 'fives',
            'avg' => 'avg_duration',
            'max' => 'max_duration',
            'min' => 'min_duration',
        ];

        $sortBy = $sortBy ?? array_key_first($validOrderByColumns);
        $sortDir = $sortDir ?? 'ASC';
        $orderColumn = $validOrderByColumns[$sortBy] ?? $validOrderByColumns['key'];
        $sortDirection = $sortDir === 'ASC' ? 'ASC' : 'DESC';

        $query = OutgoingRequestEvent::query()
            ->join('event_groupings', 'outgoing_request_events.identifier', '=', 'event_groupings.identifier')
            ->select(
                'outgoing_request_events.identifier as identifier',
                'event_groupings.value_1 as key',
                DB::raw('COUNT(outgoing_request_events.identifier) as total_count'),
                DB::raw('SUM(CASE WHEN outgoing_request_events.status_code BETWEEN 100 AND 399 THEN 1 ELSE 0 END) as twos'),
                DB::raw('SUM(CASE WHEN outgoing_request_events.status_code BETWEEN 400 AND 599 THEN 1 ELSE 0 END) as fours'),
                DB::raw('SUM(CASE WHEN outgoing_request_events.status_code BETWEEN 500 AND 999 THEN 1 ELSE 0 END) as fives'),
                DB::raw('CEIL(AVG(duration)) as avg_duration'),
                DB::raw('MAX(duration) as max_duration'),
                DB::raw('MIN(duration) as min_duration'),
            )
            ->where('outgoing_request_events.environment_id', $environment->id)
            ->where('event_groupings.type', 'outgoing_request')
            ->whereBetween('outgoing_request_events.timestamp', [$startDate->format('U.u'), $endDate->format('U.u')]);

        if ($search) {
            $query->whereLike('event_groupings.value_1', "%$search%");
        }

        $results = $query
            ->groupBy('outgoing_request_events.identifier', 'event_groupings.value_1')
            ->orderBy($orderColumn, $sortDirection)
            ->paginate($perPage)
            ->withQueryString();


        return [
            'data' => $results,
            'columns' => $this->columns,
            'sort' => [
                'column' => $sortBy,
                'direction' => $sortDirection,
            ],
        ];
    }
}
