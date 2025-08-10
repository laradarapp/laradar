<?php

declare(strict_types=1);

namespace App\Actions\Activities\Tables;

use App\Models\ExceptionEvent;
use Carbon\Carbon;
use DB;

final class ExceptionGroupsTableAction
{
    private array $columns = [
        ['key' => 'last_seen', 'label' => 'Last Seen', 'class' => 'w-40', 'sortable' => true],
        ['key' => 'exception', 'label' => 'Exception', 'class' => 'truncate text-sm'],
        ['key' => 'users_count', 'label' => 'Users', 'class' => 'text-right w-26', 'type' => 'number', 'sortable' => true],
        ['key' => 'total_count', 'label' => 'Total', 'class' => 'text-right w-26', 'type' => 'number', 'sortable' => true],
    ];

    public function handle(?string $sortBy = null, ?string $sortDir = null, ?string $search = null, int $perPage = 10): array
    {
        $sortBy ??= 'last_seen';
        $sortDir ??= 'DESC';

        $query = ExceptionEvent::query()
            ->join('event_groupings', 'exception_events.identifier', '=', 'event_groupings.identifier')
            ->select(
                'exception_events.identifier as identifier',
                'event_groupings.value_1 as class',
                'event_groupings.value_2 as exception',
                'event_groupings.value_3 as file',
                DB::raw('COUNT(exception_events.identifier) as total_count'),
                DB::raw("SUM(CASE WHEN exception_events.user != '' THEN 1 ELSE 0 END) as users_count"),
                DB::raw('MAX(exception_events.timestamp) as last_seen')
            )
            ->whereCurrentEnvironment()
            ->whereBetweenAnalyticsDates()
            ->where('event_groupings.type', 'exception');

        if ($search !== null && $search !== '' && $search !== '0') {
            $query->whereLike('event_groupings.value_2', "%$search%");
        }

        $results = $query
            ->groupBy(
                'exception_events.identifier',
                'event_groupings.value_1',
                'event_groupings.value_2',
                'event_groupings.value_3',
            )
            ->orderBy($sortBy, $sortDir)
            ->paginate($perPage)
            ->withQueryString()
            ->through(function ($item) {
                $item->last_seen = Carbon::createFromTimestamp($item->last_seen)->diffForHumans();
                $item->fullClass = $item->class;
                $item->class = last(explode('\\', (string) $item->fullClass));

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
