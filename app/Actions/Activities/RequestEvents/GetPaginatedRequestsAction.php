<?php

namespace App\Actions\Activities\RequestEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Actions\Analytics\Generic\GetAverageAction;
use App\Models\CacheEvent;
use App\Models\Environment;
use App\Models\OutgoingRequestEvent;
use App\Models\RequestEvent;
use Carbon\Carbon;
use DB;

class GetPaginatedRequestsAction
{
    public function handle(string $identifier, ?string $sortBy = null, ?string $sortDir = null, ?string $filter = null, int $perPage = 10): array
    {
        $sortBy = $sortBy ?? 'date';
        $sortDir = $sortDir ?? 'DESC';

        $query = RequestEvent::query()
            ->select([
                "timestamp as date", "identifier", "method", "url", "status_code", "duration",
            ])
            ->whereCurrentEnvironment()
            ->where('identifier', $identifier)
            ->betweenAnalyticsDates()
            ->orderBy($sortBy, $sortDir);

        $filter = $filter ? strtolower($filter) : 'all';
        if ($filter && $filter !== "all") {
            match ($filter) {
                "2xx" => $query->whereBetween('status_code', [100, 399]),
                "4xx" => $query->whereBetween('status_code', [400, 499]),
                "5xx" => $query->whereBetween('status_code', [500, 599]),
                ">avg" => $query->where('duration', '>', $this->getAvgDuration($identifier))
            };
        }

        $results = $query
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
        /** @var GetAverageAction $action */
        $action = app(GetAverageAction::class);
        return $action->handle(RequestEvent::class, "duration", $identifier) ?? 0;
    }
}
