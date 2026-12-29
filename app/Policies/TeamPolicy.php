<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Team;
use App\Models\User;

final class TeamPolicy
{
    public function view(User $user, Team $team): bool
    {
        return $team->users()->whereKey($user->getKey())->exists();
    }

    public function createEnvironment(User $user, Team $team): bool
    {
        return $this->view($user, $team);
    }
}
