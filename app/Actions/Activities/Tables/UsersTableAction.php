<?php

declare(strict_types=1);

namespace App\Actions\Activities\Tables;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\Environment;
use Carbon\Carbon;
use DB;

final class UsersTableAction
{
    private array $columns = [
        ['key' => 'user', 'label' => 'Name', 'class' => 'truncate', 'sortable' => true],
        ['key' => 'twos', 'label' => '1/2/3XX', 'class' => 'text-right w-28 hidden lg:table-cell', 'type' => 'number', 'sortable' => true],
        ['key' => 'fours', 'label' => '4XX', 'class' => 'text-right w-22 hidden lg:table-cell', 'type' => 'number', 'sortable' => true],
        ['key' => 'fives', 'label' => '5XX', 'class' => 'text-right w-22 hidden lg:table-cell', 'type' => 'number', 'sortable' => true],
        ['key' => 'total_count', 'label' => 'Requests', 'class' => 'text-right w-28', 'type' => 'number', 'sortable' => true],
        ['key' => 'last_seen', 'label' => 'Last Seen', 'class' => 'text-right w-40', 'sortable' => true],
    ];

    public function handle(?string $sortBy = null, ?string $search = null, ?string $sortDir = null, int $perPage = 10): array
    {
        $sortBy ??= 'name';
        $sortDir ??= 'ASC';

        /** @var GetReportingPeriodAction $action */
        $action = app(GetReportingPeriodAction::class);
        [$startDate, $endDate] = $action->handle();

        /** @var Environment $environment */
        $environment = app('current.environment');

        $userStatsQuery = DB::table('event_groupings')
            ->leftJoin('request_events', function ($join) use ($startDate, $endDate): void {
                $join->on('event_groupings.value_1', '=', 'request_events.user')
                    ->on('event_groupings.environment_id', '=', 'request_events.environment_id')
                    ->whereBetween('request_events.timestamp', [$startDate->timestamp, $endDate->timestamp]);
            })
            ->select(
                'event_groupings.value_1 as user_id',
                DB::raw('COUNT(request_events.id) as total_count'),
                DB::raw('SUM(CASE WHEN request_events.status_code BETWEEN 100 AND 399 THEN 1 ELSE 0 END) as twos'),
                DB::raw('SUM(CASE WHEN request_events.status_code BETWEEN 400 AND 499 THEN 1 ELSE 0 END) as fours'),
                DB::raw('SUM(CASE WHEN request_events.status_code BETWEEN 500 AND 999 THEN 1 ELSE 0 END) as fives')
            )
            ->whereRaw("event_groupings.type = 'user'")
            ->where('event_groupings.environment_id', $environment->id)
            ->groupBy('event_groupings.value_1');

        $query = DB::table(DB::raw("({$userStatsQuery->toSql()}) as user_stats"))
            ->mergeBindings($userStatsQuery)
            ->joinSub(
                DB::table('user_events')
                    ->select('user_id', 'name', 'username', 'timestamp', 'identifier')
                    ->whereRaw('(user_id, timestamp) IN (
                        SELECT user_id, MAX(timestamp) as max_timestamp
                        FROM user_events
                        WHERE environment_id = ?
                        GROUP BY user_id
                    )', [$environment->id])
                    ->where('environment_id', $environment->id),
                'latest_user',
                'user_stats.user_id',
                '=',
                'latest_user.user_id'
            )
            ->select(
                'latest_user.identifier',
                'user_stats.user_id',
                'latest_user.name as user',
                'latest_user.username',
                'user_stats.total_count',
                'user_stats.twos',
                'user_stats.fours',
                'user_stats.fives',
                'latest_user.timestamp as last_seen'
            );

        if ($search !== null && $search !== '' && $search !== '0') {
            $query->where(function ($q) use ($search): void {
                $q->where('latest_user.name', 'like', "%$search%")
                    ->orWhere('latest_user.username', 'like', "%$search%");
            });
        }

        $results = $query
            ->orderBy($sortBy, $sortDir)
            ->paginate($perPage)
            ->withQueryString()
            ->through(function ($row) {
                $row->last_seen = Carbon::createFromTimestamp($row->last_seen)
                    ->diffForHumans();

                return $row;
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
