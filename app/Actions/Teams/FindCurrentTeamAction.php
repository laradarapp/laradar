<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * Finds the team that pages without one of their own show. It serves navigation only, and never authorises anything.
 */
final class FindCurrentTeamAction
{
    /** Holds the id of the team whose members were opened last. */
    public const string SESSION_KEY = 'current_team';

    /**
     * @return Team|null the remembered team if the user is still in it, else their oldest one, if any
     */
    public function __invoke(User $user, Session $session): ?Team
    {
        return $user->teams()->find($session->get(self::SESSION_KEY)) ?? $user->teams()->oldest('teams.id')->first();
    }
}
