<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TeamRole;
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

    /**
     * Roles, removing others and invitations. Leaving the team needs only membership.
     */
    public function manageMembers(User $user, Team $team): bool
    {
        return $this->isOwner($user, $team);
    }

    public function delete(User $user, Team $team): bool
    {
        return $this->isOwner($user, $team);
    }

    private function isOwner(User $user, Team $team): bool
    {
        return $team->users()->whereKey($user->getKey())->wherePivot('role', TeamRole::Owner->value)->exists();
    }
}
