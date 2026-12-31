<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\TableQueryDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\LogDefinition;
use App\Services\ClickHouse\EventScope;

/**
 * Lists one page of log lines, by time. A ClickHouse failure is not caught: an empty list would read as "no lines".
 */
final readonly class ListLogsAction
{
    private const string WINDOW = "AND r.timestamp >= {from:DateTime('UTC')} AND r.timestamp < {until:DateTime('UTC')}";

    public function __construct(private ClickHouse $clickHouse, private LogDefinition $definition) {}

    /**
     * @return array{rows: list<array<string, mixed>>, total: int, page: int} the page is 1 if the one asked for is
     *                                                                        past the end. A context is JSON text
     */
    public function __invoke(EventScope $scope, TableQueryDto $query): array
    {
        $page = $query->page;
        $rows = $this->rows($scope, $query, $page);

        if ($rows === [] && $page > 1) {
            $page = 1;
            $rows = $this->rows($scope, $query, $page);
        }

        return ['rows' => $rows, 'total' => $rows === [] ? 0 : $this->total($scope, $query), 'page' => $page];
    }

    /**
     * The total is a query of its own. A window function would hold every line of the period in memory, contexts
     * included, and ClickHouse runs out of it.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(EventScope $scope, TableQueryDto $query, int $page): array
    {
        $columns = $this->definition->columns();
        $direction = $query->descending ? 'DESC' : 'ASC';
        // Several lines may have the same time, and need an order that is the same on every page. The context stays out
        // of it: ClickHouse would then read it for every line that it sorts, not only for those it returns.
        $order = array_map(
            fn (string $column): string => "{$column} {$direction}", ['r.timestamp', 'r.execution_id', 'r.message', 'r.level'],
        );

        return $this->clickHouse->select(
            $scope,
            'log_events AS r',
            array_map(fn (string $sql, string $name): string => "{$sql} AS {$name}", $columns, array_keys($columns)),
            $this->condition($query).' ORDER BY '.implode(', ', $order).' LIMIT {limit:UInt32} OFFSET {offset:UInt32}',
            [
                ...$this->values($query),
                'limit' => ListEventGroupsAction::PER_PAGE,
                'offset' => ($page - 1) * ListEventGroupsAction::PER_PAGE,
            ],
        );
    }

    private function total(EventScope $scope, TableQueryDto $query): int
    {
        // The summary has the answer unless it has to be narrowed. It knows only classes of levels.
        [$row] = $query->search === '' && $query->level === null && ! $query->window->needsRawEvents()
            ? $this->clickHouse->select(
                $scope, $this->definition->table($query->window), ['sum(r.events) AS total'],
                $this->definition->condition(), $this->values($query),
            )
            : $this->clickHouse->select(
                $scope, 'log_events AS r', ['count() AS total'], $this->condition($query), $this->values($query),
            );

        return (int) $row['total'];
    }

    private function condition(TableQueryDto $query): string
    {
        $matches = array_map(
            fn (string $column): string => "positionCaseInsensitiveUTF8({$column}, {search:String}) > 0",
            $this->definition->searched(),
        );

        return self::WINDOW
            .($query->level === null ? '' : ' AND lower(r.level) = {level:String}')
            .($query->search === '' ? '' : ' AND ('.implode(' OR ', $matches).')');
    }

    /**
     * @return array<string, string|int>
     */
    private function values(TableQueryDto $query): array
    {
        return [
            'from' => $query->window->start,
            'until' => $query->window->end(),
            'search' => $query->search,
            ...($query->level === null ? [] : ['level' => $query->level]),
        ];
    }
}
