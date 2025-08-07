<?php

declare(strict_types=1);

namespace App\Actions\Activities\CommandEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\CommandEvent;
use App\Models\QueryEvent;
use DB;

final class GetPaginatedCommandDataAction
{
    public function __construct(
        public GetReportingPeriodAction $datesAction,
    ) {}

    private array $columns = [
        ['key' => 'name', 'label' => 'Command', 'class' => 'truncate', 'sortable' => true],
        ['key' => 'success_count', 'label' => 'Success', 'class' => 'text-right w-26', 'type' => 'number', 'sortable' => true],
        ['key' => 'failed_count', 'label' => 'Failed', 'class' => 'text-right w-26', 'type' => 'number', 'sortable' => true],
        ['key' => 'total_count', 'label' => 'Total', 'class' => 'text-right w-26', 'type' => 'number', 'sortable' => true],
        ['key' => 'avg_duration', 'label' => 'Avg', 'class' => 'text-right w-32 hidden 2xl:table-cell', 'type' => 'microseconds', 'sortable' => true],
        ['key' => 'max_duration', 'label' => 'Max', 'class' => 'text-right w-32 hidden xl:table-cell', 'type' => 'microseconds', 'sortable' => true],
    ];

    public function handle(?string $sortBy = null, ?string $sortDir = null, ?string $search = null, int $perPage = 10): array
    {
        $sortBy = $sortBy ?? 'name';
        $sortDir = $sortDir ?? 'ASC';

        $query = CommandEvent::query()
            ->join('event_groupings', 'command_events.identifier', '=', 'event_groupings.identifier')
            ->select(
                'command_events.identifier as identifier',
                'event_groupings.value_1 as name',
                DB::raw('COUNT(command_events.identifier) as count'),
                DB::raw("SUM(CASE WHEN command_events.exit_code = 0 THEN 1 ELSE 0 END) as success_count"),
                DB::raw("SUM(CASE WHEN command_events.exit_code > 0 THEN 1 ELSE 0 END) as failed_count"),
                DB::raw('CAST(SUM(command_events.duration) AS UNSIGNED) as total_duration'),
                DB::raw('MAX(command_events.duration) as max_duration'),
                DB::raw('CEIL(AVG(command_events.duration)) as avg_duration'),
            )
            ->whereCurrentEnvironment()
            ->betweenAnalyticsDates()
            ->where('event_groupings.type', 'command');

        if ($search) {
            $query->whereLike('event_groupings.value_1', "%$search%");
        }

        $results = $query
            ->groupBy('command_events.identifier', 'event_groupings.value_1')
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
