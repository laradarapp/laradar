<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;

/**
 * Finds what to call some users, of whom the events hold only the id.
 */
final readonly class FindUserNamesAction
{
    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  list<string>  $ids
     * @return array<array-key, string> the latest username of each, or else the latest name, by id. Users with neither
     *                                  are absent
     */
    public function __invoke(EventScope $scope, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->clickHouse->select(
            $scope,
            'user_details AS u',
            [
                'u.user_id AS id',
                // As in UserDefinition: the beacon sends an empty one when it could not read it.
                "argMaxIf(u.name, u.timestamp, u.name != '') AS latest_name",
                "argMaxIf(u.username, u.timestamp, u.username != '') AS latest_username",
            ],
            'AND u.user_id IN {users:Array(String)} GROUP BY u.user_id',
            ['users' => $ids],
        );

        $names = array_map(
            fn (array $row): string => $row['latest_username'] === '' ? $row['latest_name'] : $row['latest_username'],
            array_column($rows, null, 'id'),
        );

        return array_filter($names, fn (string $name): bool => $name !== '');
    }
}
