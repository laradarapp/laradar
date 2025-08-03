<?php

namespace App\Actions\Activities\RequestEvents;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\CacheEvent;
use App\Models\Environment;
use App\Models\OutgoingRequestEvent;
use App\Models\RequestEvent;
use Carbon\Carbon;
use DB;

class GetPaginatedRequestsAction
{
    public function __construct(
        public GetReportingPeriodAction $datesAction,
    ) {}

    public function handle(string $identifier, ?string $sortBy = null, ?string $sortDir = null, int $perPage = 10): array
    {
        /** @var Environment $environment */
        $environment = app('current.environment');
        [$startDate, $endDate] = $this->datesAction->handle();

        $validOrderByColumns = [
            'date' => 'timestamp',
            'method' => 'method',
            'route' => 'route',
            'status_code' => 'status_code',
            'duration' => 'duration',
        ];

        $sortBy = $sortBy ?? 'date';
        $sortDir = $sortDir ?? 'DESC';
        $orderColumn = $validOrderByColumns[$sortBy] ?? $validOrderByColumns['date'];
        $sortDirection = $sortDir === 'ASC' ? 'ASC' : 'DESC';

        $results = RequestEvent::query()
            ->select([
                "timestamp", "identifier", "method", "url", "status_code", "duration",
            ])
            ->where('environment_id', $environment->id)
            ->where('identifier', $identifier)
            ->whereBetween('timestamp', [$startDate->format('U.u'), $endDate->format('U.u')])
            ->orderBy($orderColumn, $sortDirection)
            ->paginate($perPage)
            ->withQueryString()
            ->through(function ($requestEvent) {
                $time = Carbon::createFromTimestamp($requestEvent->timestamp);
                $requestEvent->date = $time->toIso8601String();
                return $requestEvent;
            });

        return [
            'data' => $results,
            'sort' => [
                'column' => $sortBy,
                'direction' => $sortDirection,
            ],
        ];
    }
}
