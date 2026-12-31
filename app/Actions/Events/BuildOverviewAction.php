<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\EventPageQueryDto;
use App\DTOs\Events\TableQueryDto;
use App\DTOs\Events\WindowDto;
use App\Http\Resources\Events\ExceptionGroupResource;
use App\Http\Resources\Events\JobResource;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\ExceptionDefinition;
use App\Services\ClickHouse\Definitions\JobDefinition;
use App\Services\ClickHouse\Definitions\RequestDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The props of the overview of an environment: the figures of its requests, exceptions and jobs, each computed as on the
 * page of its own.
 */
final readonly class BuildOverviewAction
{
    private const int ROWS = 5;

    public function __construct(
        private DeferFiguresAction $deferFigures,
        private SummariseEventsAction $summarise,
        private ChartEventsAction $chart,
        private ListEventGroupsAction $listGroups,
        private RequestDefinition $requests,
        private ExceptionDefinition $exceptions,
        private JobDefinition $jobs,
    ) {}

    /**
     * @return array<string, mixed> `summary`, `chart` and `table` are null when ClickHouse is unavailable
     */
    public function __invoke(EventScope $scope, EventPageQueryDto $query): array
    {
        $window = $query->table->window;

        return [
            ...$query->periodProps(),
            ...($this->deferFigures)([
                'summary' => function () use ($scope, $window): array {
                    $figures = [
                        'requests' => ($this->summarise)($scope, $this->requests, $window),
                        'exceptions' => ($this->summarise)($scope, $this->exceptions, $window),
                        'jobs' => ($this->summarise)($scope, $this->jobs, $window),
                    ];

                    return ['events' => array_sum(array_column($figures, 'events')), ...$figures];
                },
                'chart' => fn (): array => [
                    'requests' => ($this->chart)($scope, $this->requests, $window, $this->requests->seriesWithP95()),
                    'exceptions' => ($this->chart)($scope, $this->exceptions, $window),
                    'jobs' => ($this->chart)($scope, $this->jobs, $window),
                ],
                'table' => fn (): array => [
                    'exceptions' => $this->first($scope, $this->exceptions, $window, ExceptionGroupResource::class),
                    'jobs' => $this->first($scope, $this->jobs, $window, JobResource::class),
                ],
            ]),
        ];
    }

    /**
     * @param  class-string<JsonResource>  $rowResource
     * @return list<array<string, mixed>> the groups with the most events
     */
    private function first(EventScope $scope, EventDefinition $definition, WindowDto $window, string $rowResource): array
    {
        $groups = ($this->listGroups)(
            $scope, $definition, new TableQueryDto($window, search: '', sort: 'total', descending: true, page: 1),
        );

        return $rowResource::collection(array_slice($groups['rows'], 0, self::ROWS))->resolve();
    }
}
