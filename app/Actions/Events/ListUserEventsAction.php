<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\WindowDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;
use InvalidArgumentException;

/**
 * Lists one page of the requests or the exceptions of one user, the newest first. A ClickHouse failure is not caught: an empty
 * list would read as "no events".
 *
 * No index leads to a user, so ClickHouse looks at the user of every such event of the environment in the period.
 */
final readonly class ListUserEventsAction
{
    public const string REQUESTS = 'request_events';

    public const string EXCEPTIONS = 'exception_events';

    /**
     * What each table says of an event, under the same names.
     */
    private const array COLUMNS = [
        self::REQUESTS => [
            'r.timestamp AS time', "trimRight(concat(r.method, ' ', r.domain, r.path)) AS label", "'' AS message",
            'r.status AS outcome', 'r.duration AS duration', 'r.execution_id AS execution',
        ],
        self::EXCEPTIONS => [
            'r.timestamp AS time', 'r.class AS label', 'r.message',
            "if(r.handled = 1, 'handled', 'unhandled') AS outcome", 'NULL AS duration', 'r.execution_id AS execution',
        ],
    ];

    /**
     * What the summary calls the events of each table.
     */
    private const array OUTCOMES = [self::REQUESTS => 'request', self::EXCEPTIONS => 'exception'];

    /**
     * The message is no part of it: see ListGroupEventsAction.
     */
    private const string ORDER = 'r.timestamp DESC, r.execution_id DESC, r.group_hash DESC';

    public function __construct(private ClickHouse $clickHouse, private UserDefinition $definition) {}

    /**
     * @param  string  $table  REQUESTS or EXCEPTIONS
     * @param  string  $group  the hash of the user's id
     * @param  string  $user  the id itself
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, last_page: int} the page is 1 if the one
     *                                                                                        asked for is past the last
     *                                                                                        that can be reached
     */
    public function __invoke(
        EventScope $scope,
        string $table,
        string $group,
        string $user,
        WindowDto $window,
        int $page = 1,
        int $perPage = ListGroupEventsAction::PER_PAGE,
    ): array {
        if (! isset(self::COLUMNS[$table])) {
            throw new InvalidArgumentException('This table does not say who caused its events.');
        }

        // First, so that no offset past the end reaches ClickHouse.
        $total = $this->total($scope, $table, $group, $window);
        $lastPage = max(1, min(ListGroupEventsAction::LAST_PAGE, (int) ceil($total / $perPage)));
        $page = $page > $lastPage ? 1 : $page;

        return [
            'rows' => $total === 0 ? [] : $this->rows($scope, $table, $user, $window, $page, $perPage),
            'total' => $total,
            'page' => $page,
            'last_page' => $lastPage,
        ];
    }

    private function total(EventScope $scope, string $table, string $group, WindowDto $window): int
    {
        [$row] = $this->clickHouse->select(
            $scope,
            $this->definition->table($window),
            ['sum(r.events) AS total'],
            $this->definition->condition($group)." AND r.outcome = '".self::OUTCOMES[$table]."'",
            ['from' => $window->start, 'until' => $window->end(), 'group' => $group],
        );

        return (int) $row['total'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(EventScope $scope, string $table, string $user, WindowDto $window, int $page, int $perPage): array
    {
        return $this->clickHouse->select(
            $scope,
            "{$table} AS r",
            self::COLUMNS[$table],
            "AND r.user = {user:String} AND r.timestamp >= {from:DateTime('UTC')} AND r.timestamp < {until:DateTime('UTC')} "
                .'ORDER BY '.self::ORDER.' LIMIT {limit:UInt32} OFFSET {offset:UInt32}',
            [
                'user' => $user,
                'from' => $window->start,
                'until' => $window->end(),
                'limit' => $perPage,
                'offset' => ($page - 1) * $perPage,
            ],
        );
    }
}
