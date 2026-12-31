<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\ExecutionIdDto;
use App\DTOs\Events\TableQueryDto;
use App\DTOs\Events\WindowDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;
use InvalidArgumentException;

/**
 * Lists one page of the events of one group. A ClickHouse failure is not caught: an empty list would read as "no events".
 */
final readonly class ListGroupEventsAction
{
    public const int PER_PAGE = 50;

    /**
     * How many events an open row shows.
     */
    public const int LATEST = 6;

    /**
     * ClickHouse sorts all events up to the page that is asked for, and holds them in memory meanwhile. This is as deep
     * as was measured: a million events.
     */
    public const int LAST_PAGE = 20_000;

    /**
     * Columns that never decide the order. ClickHouse would hold the message of every exception of the group while it sorts:
     * for a million of them that took 281 MiB instead of 75. One execution does not report two in the same microsecond.
     */
    private const array NOT_SORTED = ['message'];

    public function __construct(
        private ClickHouse $clickHouse,
        private FindUserNamesAction $findUserNames,
        private FindExecutionsAction $findExecutions,
    ) {}

    /**
     * @param  string  $group  its hash
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, last_page: int} the page is 1 if the one
     *                                                                                        asked for is past the last
     *                                                                                        that can be reached. A row
     *                                                                                        with a `user` has the hash
     *                                                                                        of the id as `user_group`,
     *                                                                                        both null for a guest. An
     *                                                                                        `execution` is null where
     *                                                                                        its id leads nowhere
     */
    public function __invoke(
        EventScope $scope,
        EventDefinition&HasGroupPage $definition,
        string $group,
        TableQueryDto $query,
        int $perPage = self::PER_PAGE,
    ): array {
        if (! in_array($query->sort, array_intersect(HasGroupPage::EVENT_SORTS, array_keys($definition->eventColumns())), true)) {
            throw new InvalidArgumentException('The events cannot be sorted by this column.');
        }

        // First, so that no offset past the end reaches ClickHouse.
        $total = $this->total($scope, $definition, $group, $query->window);
        $lastPage = max(1, min(self::LAST_PAGE, (int) ceil($total / $perPage)));
        $page = $query->page > $lastPage ? 1 : $query->page;

        return [
            'rows' => $total === 0 ? [] : $this->withExecutions(
                $scope,
                $definition,
                $this->withUserNames($scope, $this->rows($scope, $definition, $group, $query, $page, $perPage)),
            ),
            'total' => $total,
            'page' => $page,
            'last_page' => $lastPage,
        ];
    }

    private function total(EventScope $scope, EventDefinition $definition, string $group, WindowDto $window): int
    {
        [$row] = $this->clickHouse->select(
            $scope,
            $definition->table($window),
            ['sum(r.events) AS total'],
            $definition->condition($group),
            ['from' => $window->start, 'until' => $window->end(), 'group' => $group],
        );

        return (int) $row['total'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(
        EventScope $scope,
        EventDefinition&HasGroupPage $definition,
        string $group,
        TableQueryDto $query,
        int $page,
        int $perPage,
    ): array {
        $columns = $definition->eventColumns();
        $direction = $query->descending ? 'DESC' : 'ASC';
        // The other columns decide between equals, or an event could appear on two pages and another on none.
        $order = [
            "{$query->sort} {$direction} NULLS LAST",
            "r.timestamp {$direction}",
            ...array_diff(array_keys($columns), HasGroupPage::EVENT_SORTS, self::NOT_SORTED),
            ...(isset($columns['duration']) ? ['duration'] : []),
        ];

        return $this->clickHouse->select(
            $scope,
            $definition->eventTable(),
            array_map(fn (string $sql, string $name): string => "{$sql} AS {$name}", $columns, array_keys($columns)),
            'AND r.group_hash = {group:String} '
                ."AND r.timestamp >= {from:DateTime('UTC')} AND r.timestamp < {until:DateTime('UTC')} "
                .'ORDER BY '.implode(', ', $order).' LIMIT {limit:UInt32} OFFSET {offset:UInt32}',
            [
                'group' => $group,
                'from' => $query->window->start,
                'until' => $query->window->end(),
                'limit' => $perPage,
                'offset' => ($page - 1) * $perPage,
            ],
        );
    }

    /**
     * Looks up the listed users only. A join would have to read the user of every event of the group.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withUserNames(EventScope $scope, array $rows): array
    {
        if (! isset($rows[0]['user'])) {
            return $rows;
        }

        $ids = array_values(array_unique(array_filter(array_column($rows, 'user'), fn (string $id): bool => $id !== '')));
        $names = ($this->findUserNames)($scope, $ids);

        return array_map(fn (array $row): array => [
            ...$row,
            'user' => $row['user'] === '' ? null : $names[$row['user']] ?? $row['user'],
            'user_group' => $row['user'] === '' ? null : UserDefinition::hashOf($row['user']),
        ], $rows);
    }

    /**
     * Turns the id of each execution into what the page needs to lead to it. Only what was run by another execution names
     * that one, which is looked up for the listed events only. Its type and name are null if it has no record of its own.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withExecutions(EventScope $scope, HasGroupPage $definition, array $rows): array
    {
        $found = $definition->isRunByOther()
            ? ($this->findExecutions)($scope, array_values(array_unique(array_column($rows, 'execution'))))
            : [];

        return array_map(fn (array $row): array => [
            ...$row,
            'execution' => ExecutionIdDto::from($row['execution']) === null ? null : [
                'id' => $row['execution'],
                'type' => $found[$row['execution']]['type'] ?? null,
                'name' => $found[$row['execution']]['name'] ?? null,
            ],
        ], $rows);
    }
}
