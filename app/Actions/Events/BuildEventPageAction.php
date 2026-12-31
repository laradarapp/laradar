<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\EventPageQueryDto;
use App\DTOs\Events\TableQueryDto;
use App\DTOs\Events\WindowDto;
use App\Http\Resources\Events\GroupEventResource;
use App\Http\Resources\Events\UserEventResource;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\Definitions\LogDefinition;
use App\Services\ClickHouse\Definitions\RequestDefinition;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The props that every event page has. The browser asks for the figures after it has opened the page.
 */
final readonly class BuildEventPageAction
{
    public function __construct(
        private DeferFiguresAction $deferFigures,
        private SummariseEventsAction $summarise,
        private ChartEventsAction $chart,
        private ListEventGroupsAction $listGroups,
        private ListLogsAction $listLogs,
        private ListGroupEventsAction $listEvents,
        private FindUserAction $findUser,
        private ListUserEventsAction $listUserEvents,
    ) {}

    /**
     * @param  class-string<JsonResource>  $rowResource
     * @return array<string, mixed> `summary`, `chart` and `table` are null when ClickHouse is unavailable, and so is
     *                              `opened`, which exists only while a row is open
     */
    public function __invoke(EventScope $scope, EventDefinition $definition, EventPageQueryDto $query, string $rowResource): array
    {
        $table = $query->table;

        return [
            ...$query->periodProps(),
            'query' => [
                'search' => $table->search, 'sort' => $table->sort, 'descending' => $table->descending, 'open' => $query->group,
                ...($definition instanceof LogDefinition ? ['level' => $table->level] : []),
            ],
            ...($this->deferFigures)([
                'summary' => fn (): array => [
                    ...($this->summarise)($scope, $definition, $table->window),
                    ...($definition instanceof UserDefinition ? ['all_requests' => $this->allRequests($scope, $query)] : []),
                ],
                'chart' => fn (): array => ($this->chart)($scope, $definition, $table->window),
                'table' => function () use ($scope, $definition, $table, $rowResource): array {
                    $result = $definition instanceof LogDefinition
                        ? ($this->listLogs)($scope, $table)
                        : ($this->listGroups)($scope, $definition, $table);

                    return [
                        ...$result,
                        'rows' => $rowResource::collection($result['rows'])->resolve(),
                        'per_page' => ListEventGroupsAction::PER_PAGE,
                    ];
                },
            ]),
            // In a request of its own: the page does not wait for it, and opening another row asks for nothing else.
            ...($query->group !== null && ($definition instanceof HasGroupPage || $definition instanceof UserDefinition)
                ? ($this->deferFigures)([
                    'opened' => fn (): array => $definition instanceof UserDefinition
                        ? $this->openedUser($scope, $definition, $table->window, $query->group)
                        : $this->opened($scope, $definition, $table->window, $query->group),
                ], 'opened') : []),
        ];
    }

    /**
     * @return array<string, mixed> the chart of one group and its latest events
     */
    private function opened(EventScope $scope, EventDefinition&HasGroupPage $definition, WindowDto $window, string $group): array
    {
        $events = ($this->listEvents)(
            $scope,
            $definition,
            $group,
            new TableQueryDto($window, search: '', sort: 'time', descending: true, page: 1),
            ListGroupEventsAction::LATEST,
        );

        return [
            'id' => $group,
            'chart' => ($this->chart)($scope, $definition, $window, group: $group),
            'rows' => GroupEventResource::collection($events['rows'])->resolve(),
            'total' => $events['total'],
        ];
    }

    /**
     * @return array<string, mixed> the same of one user, whose latest events are requests and exceptions together
     */
    private function openedUser(EventScope $scope, UserDefinition $definition, WindowDto $window, string $group): array
    {
        $user = ($this->findUser)($scope, $group);
        $rows = [];
        $total = 0;

        foreach ($user === null ? [] : [ListUserEventsAction::REQUESTS, ListUserEventsAction::EXCEPTIONS] as $table) {
            $events = ($this->listUserEvents)(
                $scope, $table, $group, $user['id'], $window, perPage: ListGroupEventsAction::LATEST,
            );
            $rows = [...$rows, ...$events['rows']];
            $total += $events['total'];
        }

        // As ClickHouse writes them, times have one length and sort as text.
        usort($rows, fn (array $a, array $b): int => $b['time'] <=> $a['time']);

        return [
            'id' => $group,
            'chart' => ($this->chart)($scope, $definition, $window, $definition->seriesOfOne(), $group),
            'rows' => UserEventResource::collection(array_slice($rows, 0, ListGroupEventsAction::LATEST))->resolve(),
            'total' => $total,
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
