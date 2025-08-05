<?php

declare(strict_types=1);

namespace App\Actions\Activities\CommandEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\CommandEvent;
use App\Models\QueryEvent;
use App\Services\EventAnalyticsService;
use Carbon\Carbon;
use DB;

final class GetPaginatedCommandRunsActions
{
    public function __construct(
        public GetReportingPeriodAction $datesAction,
    ) {}

    public function handle(string $identifier, ?string $filter, ?string $sortBy = null, ?string $sortDir = null, int $perPage = 10): array
    {
        $sortBy = $sortBy ?? 'date';
        $sortDir = $sortDir ?? 'DESC';

        $query = CommandEvent::query()
            ->select([
                "timestamp as date", "identifier", "command", "exit_code", "duration",
            ])
            ->whereCurrentEnvironment()
            ->betweenAnalyticsDates()
            ->where('identifier', $identifier);

        $filter = $filter ? strtolower($filter) : 'all';
        if ($filter && $filter !== "all") {
            match ($filter) {
                "success" => $query->where('exit_code', 0),
                "failure" => $query->where('exit_code', '>', 0),
                ">avg" => $query->where('duration', '>', $this->getAvgDuration($identifier))
            };
        }

        $results = $query
            ->orderBy($sortBy, $sortDir)
            ->paginate($perPage)
            ->withQueryString()
            ->through(function ($requestEvent) {
                $requestEvent->date = Carbon::createFromTimestamp($requestEvent->date)
                    ->toIso8601String();
                return $requestEvent;
            });

        return [
            'data' => $results,
            'sort' => [
                'column' => $sortBy,
                'direction' => $sortDir,
            ],
        ];
    }

    private function getAvgDuration(string $identifier): int
    {
        /** @var EventAnalyticsService $service */
        $service = app(EventAnalyticsService::class);
        $data = $service->getSummaryStats(
            model: CommandEvent::class,
            aggregations: ["duration" => ['AVG']],
            filters: ["identifier" => $identifier],
        );

        return (int)$data['avg_duration'] ?? 0;
    }
}
