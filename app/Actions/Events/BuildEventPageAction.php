<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\EventPageQueryDto;
use App\Enums\Period;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\LogDefinition;
use App\Services\ClickHouse\Definitions\RequestDefinition;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;
use Closure;
use Illuminate\Http\Resources\Json\JsonResource;
use Inertia\DeferProp;
use Inertia\Inertia;

/**
 * The props that every event page has. The browser asks for the figures after it has opened the page.
 */
final readonly class BuildEventPageAction
{
    public function __construct(
        private SummariseEventsAction $summarise,
        private ChartEventsAction $chart,
        private ListEventGroupsAction $listGroups,
        private ListLogsAction $listLogs,
    ) {}

    /**
     * @param  class-string<JsonResource>  $rowResource
     * @return array<string, mixed> `summary`, `chart` and `table` are null when ClickHouse is unavailable
     */
    public function __invoke(EventScope $scope, EventDefinition $definition, EventPageQueryDto $query, string $rowResource): array
    {
        $table = $query->table;
        $isUnavailable = false;

        // After the first failure the others are not tried: each would wait for a timeout of its own. The page says
        // that the figures are unavailable, because empty ones would read as "no traffic".
        $defer = function (Closure $read) use (&$isUnavailable): DeferProp {
            return Inertia::defer(function () use ($read, &$isUnavailable): ?array {
                if ($isUnavailable) {
                    return null;
                }

                try {
                    return $read();
                } catch (ClickHouseException $exception) {
                    report($exception);
                    $isUnavailable = true;

                    return null;
                }
            }, 'figures');
        };

        return [
            'period' => ['value' => $query->period->value, 'width' => $table->window->width, 'now' => now()->getTimestamp()],
            'periods' => array_map(fn (Period $period): string => $period->value, $query->periods),
            'query' => ['search' => $table->search, 'sort' => $table->sort, 'descending' => $table->descending],
            'summary' => $defer(fn (): array => [
                ...($this->summarise)($scope, $definition, $table->window),
                ...($definition instanceof UserDefinition ? ['all_requests' => $this->allRequests($scope, $query)] : []),
            ]),
            'chart' => $defer(fn (): array => ($this->chart)($scope, $definition, $table->window)),
            'table' => $defer(function () use ($scope, $definition, $table, $rowResource): array {
                $result = $definition instanceof LogDefinition
                    ? ($this->listLogs)($scope, $table)
                    : ($this->listGroups)($scope, $definition, $table);

                return [
                    ...$result,
                    'rows' => $rowResource::collection($result['rows'])->resolve(),
                    'per_page' => ListEventGroupsAction::PER_PAGE,
                ];
            }),
        ];
    }

    /**
     * What the requests of signed-in users are a share of.
     */
    private function allRequests(EventScope $scope, EventPageQueryDto $query): int
    {
        return ($this->summarise)($scope, new RequestDefinition, $query->table->window)['events'];
    }
}
