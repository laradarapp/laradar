<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\EventPageQueryDto;
use App\Http\Resources\Events\UserEventResource;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;

/**
 * The props of the page of one user. The browser asks for the figures after it has opened the page.
 */
final readonly class BuildUserPageAction
{
    public function __construct(
        private DeferFiguresAction $deferFigures,
        private FindUserAction $findUser,
        private SummariseEventsAction $summarise,
        private ChartEventsAction $chart,
        private ListUserEventsAction $listEvents,
        private UserDefinition $definition,
    ) {}

    /**
     * @param  EventPageQueryDto  $query  whose group is the hash of the user's id
     * @param  string  $list  the only one to read: `requests` or `exceptions`
     * @return array<string, mixed> `person` is who it is: the name `user` belongs to who is signed in, on every page. It is
     *                              null when nothing is stored of the user. It and the others are null when ClickHouse is
     *                              unavailable. The chosen list is in `table`
     */
    public function __invoke(EventScope $scope, EventPageQueryDto $query, string $list): array
    {
        $table = $query->table;
        $group = (string) $query->group;
        // Two props need it, so the first one to ask reads it.
        $found = null;
        $find = function () use ($scope, $group, &$found): ?array {
            $found ??= ['user' => ($this->findUser)($scope, $group)];

            return $found['user'];
        };
        $listChosen = function () use ($scope, $group, $table, $find, $list): array {
            $user = $find();
            $events = $list === 'exceptions' ? ListUserEventsAction::EXCEPTIONS : ListUserEventsAction::REQUESTS;
            $result = $user === null
                ? ['rows' => [], 'total' => 0, 'page' => 1, 'last_page' => 1]
                : ($this->listEvents)($scope, $events, $group, $user['id'], $table->window, $table->page);

            return [
                ...$result,
                'rows' => UserEventResource::collection($result['rows'])->resolve(),
                'per_page' => ListGroupEventsAction::PER_PAGE,
            ];
        };

        return [
            ...$query->periodProps(),
            'query' => ['sort' => $table->sort, 'descending' => $table->descending, 'list' => $list],
            ...($this->deferFigures)([
                // First, so that a failure here leaves out the others too: only then does null not mean an unknown user.
                'person' => $find,
                'summary' => fn (): array => $this->summary($scope, $query, $group),
                'chart' => fn (): array => ($this->chart)(
                    $scope, $this->definition, $table->window, $this->definition->seriesOfOne(), $group,
                ),
                'table' => $listChosen,
            ]),
        ];
    }

    /**
     * Without a comparison: the definition compares the number of users.
     *
     * @return array{events: int, requests: int, exceptions: int}
     */
    private function summary(EventScope $scope, EventPageQueryDto $query, string $group): array
    {
        ['events' => $events, 'requests' => $requests] = ($this->summarise)($scope, $this->definition, $query->table->window, $group);

        return ['events' => $events, 'requests' => $requests, 'exceptions' => $events - $requests];
    }
}
