<?php

namespace App\Actions\Activities\Tables;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\Environment;
use App\Models\OutgoingRequestEvent;
use DB;

class OutgoingHostsTableAction
{
    private array $columns = [
        ['key' => 'host', 'label' => 'Host', 'class' => 'truncate', 'sortable' => true],
        ['key' => 'twos', 'label' => '1/2/3XX', 'class' => 'text-right w-24', 'type' => 'number', 'sortable' => true],
        ['key' => 'fours', 'label' => '4XX', 'class' => 'text-right w-22', 'type' => 'number', 'sortable' => true],
        ['key' => 'fives', 'label' => '5XX', 'class' => 'text-right w-22', 'type' => 'number', 'sortable' => true],
        ['key' => 'total_count', 'label' => 'Total', 'class' => 'text-right w-22', 'type' => 'number', 'sortable' => true],
        ['key' => 'avg_duration', 'label' => 'Avg', 'class' => 'text-right w-28 hidden xl:table-cell', 'type' => 'microseconds', 'sortable' => true],
        ['key' => 'max_duration', 'label' => 'Max', 'class' => 'text-right w-28 hidden 2xl:table-cell', 'type' => 'microseconds', 'sortable' => true],
    ];

    public function handle(?string $sortBy = null, ?string $sortDir = null, ?string $search = null, int $perPage = 10): array
    {
        $sortBy = $sortBy ?? 'host';
        $sortDir = $sortDir ?? 'ASC';

        $query = OutgoingRequestEvent::query()
            ->join('event_groupings', 'outgoing_request_events.identifier', '=', 'event_groupings.identifier')
            ->select(
                'outgoing_request_events.identifier as identifier',
                'event_groupings.value_1 as host',
                DB::raw('COUNT(outgoing_request_events.identifier) as total_count'),
                DB::raw('SUM(CASE WHEN outgoing_request_events.status_code BETWEEN 100 AND 399 THEN 1 ELSE 0 END) as twos'),
                DB::raw('SUM(CASE WHEN outgoing_request_events.status_code BETWEEN 400 AND 599 THEN 1 ELSE 0 END) as fours'),
                DB::raw('SUM(CASE WHEN outgoing_request_events.status_code BETWEEN 500 AND 999 THEN 1 ELSE 0 END) as fives'),
                DB::raw('CEIL(AVG(duration)) as avg_duration'),
                DB::raw('MAX(duration) as max_duration'),
                DB::raw('MIN(duration) as min_duration'),
            )
            ->whereCurrentEnvironment()
            ->whereBetweenAnalyticsDates()
            ->where('event_groupings.type', 'outgoing_request');

        if ($search) {
            $query->whereLike('event_groupings.value_1', "%$search%");
        }

        $results = $query
            ->groupBy('outgoing_request_events.identifier', 'event_groupings.value_1')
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
