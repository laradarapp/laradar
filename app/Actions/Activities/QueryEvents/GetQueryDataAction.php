<?php

declare(strict_types=1);

namespace App\Actions\Activities\QueryEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\Environment;
use App\Models\EventGrouping;
use App\Models\QueryEvent;
use App\Services\EventAnalyticsService;
use DB;

final class GetQueryDataAction
{
    public function __construct(
        public EventAnalyticsService $analyticsService,
    ) {}

    public function handle(string $identifier)
    {
        $eventGroup = EventGrouping::query()
            ->where('identifier', $identifier)
            ->where("type", "query")
            ->first();

        $summary = $this->analyticsService->getSummaryStats(
            QueryEvent::class,
            ["duration" => ["SUM", "AVG", "MIN", "MAX"]],
            ["identifier" => $identifier]
        );

        if (! $summary) {
            return [
                'identifier' => $identifier,
                'total_count' => 0,
                'sum_duration' => 0,
                'avg_duration' => null,
                'min_duration' => null,
                'max_duration' => null,
                'sql' => $eventGroup->value_1 ?? null,
                'connection' => $eventGroup->value_2 ?? null,
            ];
        }

        $summary['identifier'] = $identifier;
        $summary['sql'] = $eventGroup->value_1 ?? null;
        $summary['connection'] = $eventGroup->value_2 ?? null;

        return $summary;
    }
}
