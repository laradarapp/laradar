<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;

/**
 * Finds who a user is, whatever the period: a page of a period without events needs its heading too. A ClickHouse failure is
 * not caught.
 */
final readonly class FindUserAction
{
    public function __construct(private ClickHouse $clickHouse, private UserDefinition $definition) {}

    /**
     * @param  string  $group  the hash of the user's id
     * @return array{id: string, name: string, username: string}|null null if no event of the user is stored. Without a name,
     *                                                                the id stands in for it
     */
    public function __invoke(EventScope $scope, string $group): ?array
    {
        $users = $this->clickHouse->select(
            $scope,
            'event_rollups AS r',
            ['any(r.labels)[1] AS id'],
            "AND r.source = '{$this->definition->source()}' AND r.group_hash = {group:String} GROUP BY r.group_hash",
            ['group' => $group],
        );

        if ($users === []) {
            return null;
        }

        $id = $users[0]['id'];

        [$latest] = $this->clickHouse->select(
            $scope,
            'user_details AS u',
            [
                // As in UserDefinition: the beacon sends an empty one when it could not read it.
                "argMaxIf(u.name, u.timestamp, u.name != '') AS latest_name",
                "argMaxIf(u.username, u.timestamp, u.username != '') AS latest_username",
            ],
            'AND u.user_id = {user:String}',
            ['user' => $id],
        );

        return [
            'id' => $id,
            'name' => $latest['latest_name'] === '' ? $id : $latest['latest_name'],
            'username' => $latest['latest_username'],
        ];
    }
}
