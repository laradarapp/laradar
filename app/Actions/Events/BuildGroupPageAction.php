<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\EventPageQueryDto;
use App\Http\Resources\Events\GroupEventResource;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\EventScope;

/**
 * The props of the page of one group. The browser asks for the figures after it has opened the page.
 */
final readonly class BuildGroupPageAction
{
    public function __construct(
        private DeferFiguresAction $deferFigures,
        private FindGroupAction $findGroup,
        private SummariseEventsAction $summarise,
        private ChartEventsAction $chart,
        private ListGroupEventsAction $listEvents,
    ) {}

    /**
     * @return array<string, mixed> `summary`, `chart` and `table` are null when ClickHouse is unavailable. `group` is
     *                              null then too, and when nothing is stored of the group
     */
    public function __invoke(EventScope $scope, EventDefinition&HasGroupPage $definition, EventPageQueryDto $query): array
    {
        $table = $query->table;
        $group = (string) $query->group;

        return [
            ...$query->periodProps(),
            'query' => ['sort' => $table->sort, 'descending' => $table->descending],
            ...($this->deferFigures)([
                // First, so that a failure here leaves out the others too: only then does null not mean an unknown group.
                'group' => fn (): ?array => ($this->findGroup)($scope, $definition, $group),
                'summary' => fn (): array => ($this->summarise)($scope, $definition, $table->window, $group),
                'chart' => fn (): array => ($this->chart)($scope, $definition, $table->window, group: $group),
                'table' => function () use ($scope, $definition, $table, $group): array {
                    $result = ($this->listEvents)($scope, $definition, $group, $table);

                    return [
                        ...$result,
                        'rows' => GroupEventResource::collection($result['rows'])->resolve(),
                        'per_page' => ListGroupEventsAction::PER_PAGE,
                    ];
                },
            ]),
        ];
    }
}
