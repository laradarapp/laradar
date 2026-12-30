<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\TableQueryDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\EventScope;
use InvalidArgumentException;

/**
 * Lists one page of the groups of an event type. A ClickHouse failure is not caught: an empty list would read as "no
 * traffic".
 */
final readonly class ListEventGroupsAction
{
    public const int PER_PAGE = 25;

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @return array{rows: list<array<string, mixed>>, total: int, page: int} the page is 1 if the one asked for is
     *                                                                        past the end
     */
    public function __invoke(EventScope $scope, EventDefinition $definition, TableQueryDto $query): array
    {
        if (! in_array($query->sort, $definition->sorts(), true)) {
            throw new InvalidArgumentException('The events cannot be sorted by this column.');
        }

        $page = $query->page;
        $rows = $this->rows($scope, $definition, $query, $page);

        if ($rows === [] && $page > 1) {
            $page = 1;
            $rows = $this->rows($scope, $definition, $query, $page);
        }

        return [
            'rows' => array_map(fn (array $row): array => array_diff_key($row, ['group_count' => 0]), $rows),
            'total' => (int) ($rows[0]['group_count'] ?? 0),
            'page' => $page,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(EventScope $scope, EventDefinition $definition, TableQueryDto $query, int $page): array
    {
        $columns = ['group_hash' => 'r.group_hash', ...$definition->columns(), 'group_count' => 'count() OVER ()'];
        $matches = array_map(
            fn (string $column): string => "positionCaseInsensitiveUTF8({$column}, {search:String}) > 0",
            $definition->searched(),
        );

        return $this->clickHouse->select(
            $scope,
            $definition->joinedTable($query->window),
            array_map(fn (string $sql, string $name): string => "{$sql} AS {$name}", $columns, array_keys($columns)),
            $definition->condition()
                .' GROUP BY r.group_hash'
                .($query->search === '' ? '' : ' HAVING '.implode(' OR ', $matches))
                // The hash decides between equals, or a group could appear on two pages and another on none.
                ." ORDER BY {$query->sort} ".($query->descending ? 'DESC' : 'ASC').' NULLS LAST, r.group_hash'
                .' LIMIT {limit:UInt32} OFFSET {offset:UInt32}',
            [
                'from' => $query->window->start,
                'until' => $query->window->end(),
                'search' => $query->search,
                'limit' => self::PER_PAGE,
                'offset' => ($page - 1) * self::PER_PAGE,
            ],
        );
    }
}
