<?php

declare(strict_types=1);

namespace App\Actions\Activities\QueryEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\Environment;
use App\Models\EventGrouping;
use App\Models\QueryEvent;
use DB;

final class GetQueryDataAction
{
    public function __construct(
        public GetReportingPeriodAction $datesAction,
    ) {}

    public function handle(string $identifier)
    {
        /** @var Environment $environment */
        $environment = app('current.environment');
        [$startDate, $endDate] = $this->datesAction->handle();

        $eventGroup = EventGrouping::whereIdentifier($identifier)->first();

        $result = QueryEvent::query()
            ->select(
                'identifier',
                DB::raw('COUNT(*) as count'),
                DB::raw('CAST(SUM(duration) AS UNSIGNED) as total_duration'),
                DB::raw('CEIL(AVG(duration)) as avg_duration'),
                DB::raw('MIN(duration) as min_duration'),
                DB::raw('MAX(duration) as max_duration'),
            )
            ->where('identifier', $identifier)
            ->where('environment_id', $environment->id)
            ->whereBetween('timestamp', [$startDate->format('U.u'), $endDate->format('U.u')])
            ->groupBy('identifier')
            ->get()
            ->map(function ($item) use ($eventGroup): QueryEvent {
                $item->sql = $eventGroup->value_1;
                $item->connection = $eventGroup->value_2;

                return $item;
            })
            ->first();

        if (! $result) {
            return (object) [
                'identifier' => $identifier,
                'count' => 0,
                'total_duration' => 0,
                'avg_duration' => null,
                'min_duration' => null,
                'max_duration' => null,
                'sql' => $eventGroup->value_1 ?? null,
                'connection' => $eventGroup->value_2 ?? null,
            ];
        }

        return $result;
    }
}
