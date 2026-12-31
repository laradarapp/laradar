<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\EventScope;

/**
 * Finds what a group is called, whatever the period: a page of a period without events needs its heading too.
 */
final readonly class FindGroupAction
{
    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @return array<string, string>|null the columns that name the group, or null if nothing is stored of it
     */
    public function __invoke(EventScope $scope, EventDefinition&HasGroupPage $definition, string $group): ?array
    {
        $columns = array_intersect_key($definition->columns(), array_flip($definition->groupName()));

        $rows = $this->clickHouse->select(
            $scope,
            'event_rollups AS r',
            array_map(fn (string $sql, string $name): string => "{$sql} AS {$name}", $columns, array_keys($columns)),
            "AND r.source = '{$definition->source()}' AND r.group_hash = {group:String} GROUP BY r.group_hash",
            ['group' => $group],
        );

        return $rows[0] ?? null;
    }
}
