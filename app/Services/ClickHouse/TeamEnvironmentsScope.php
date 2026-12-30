<?php

declare(strict_types=1);

namespace App\Services\ClickHouse;

use App\Models\Environment;
use App\Models\User;

/**
 * Limits an event read to the environments of the teams that a user is in now. Build it only from the signed-in user,
 * never from a request value.
 */
final readonly class TeamEnvironmentsScope
{
    /**
     * @param  list<string>  $environmentUuids
     */
    private function __construct(public array $environmentUuids) {}

    public static function forUser(User $user): self
    {
        return new self(
            Environment::query()->whereIn('team_id', $user->teams()->select('teams.id'))->pluck('uuid')->values()->all(),
        );
    }
}
