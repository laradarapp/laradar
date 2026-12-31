<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\EventPageQueryDto;
use App\DTOs\Events\OpenExceptionDto;
use App\DTOs\Events\WindowDto;
use App\Http\Resources\Events\CallerResource;
use App\Http\Resources\Events\GroupEventResource;
use App\Http\Resources\Events\WorkResource;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\Definitions\RunsWork;
use App\Services\ClickHouse\EventScope;
use Closure;
use Illuminate\Http\Resources\Json\JsonResource;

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
        private ListCallersAction $listCallers,
        private ListWorkAction $listWork,
        private FindFramesAction $findFrames,
    ) {}

    /**
     * @param  OpenExceptionDto|null  $open  only on the page of exceptions
     * @return array<string, mixed> `summary`, `chart` and `table` are null when ClickHouse is unavailable. `group` is
     *                              null then too, and when nothing is stored of the group. What ran its events is in
     *                              `callers`, or what it ran itself in `queries` and `outgoing_requests`.
     *                              `opened` exists only while an exception is open
     */
    public function __invoke(
        EventScope $scope,
        EventDefinition&HasGroupPage $definition,
        EventPageQueryDto $query,
        ?OpenExceptionDto $open = null,
    ): array {
        $table = $query->table;
        $group = (string) $query->group;

        return [
            ...$query->periodProps(),
            'query' => ['sort' => $table->sort, 'descending' => $table->descending, 'open' => $open?->id],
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
            // In a request of its own: these read far more events than the rest, which does not wait for them.
            ...($this->deferFigures)($this->work($scope, $definition, $group, $table->window), 'work'),
            ...($open === null ? [] : ($this->deferFigures)([
                'opened' => fn (): array => [
                    'id' => $open->id, 'frames' => ($this->findFrames)($scope, $group, execution: $open->key, moment: $open->moment),
                ],
            ], 'opened')),
        ];
    }

    /**
     * @return array<string, Closure(): array<string, mixed>>
     */
    private function work(EventScope $scope, EventDefinition&HasGroupPage $definition, string $group, WindowDto $window): array
    {
        if ($definition instanceof RunsWork) {
            $work = fn (string $table): Closure => fn (): array => $this->rows(
                ($this->listWork)($scope, $definition, $group, $window, $table), WorkResource::class,
            );

            return ['queries' => $work(ListWorkAction::QUERIES), 'outgoing_requests' => $work(ListWorkAction::OUTGOING_REQUESTS)];
        }

        return ['callers' => fn (): array => $this->rows(($this->listCallers)($scope, $definition, $group, $window), CallerResource::class)];
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, total: int}  $result
     * @param  class-string<JsonResource>  $resource
     * @return array<string, mixed>
     */
    private function rows(array $result, string $resource): array
    {
        return ['rows' => $resource::collection($result['rows'])->resolve(), 'total' => $result['total']];
    }
}
