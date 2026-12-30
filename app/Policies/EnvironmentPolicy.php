<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Environment;
use App\Models\User;

final class EnvironmentPolicy
{
    public function view(User $user, Environment $environment): bool
    {
        return $user->can('view', $environment->team);
    }

    /**
     * Its names and its ingest token.
     */
    public function update(User $user, Environment $environment): bool
    {
        return $user->can('view', $environment->team);
    }

    /**
     * Whoever may delete a team may delete each of its environments.
     */
    public function delete(User $user, Environment $environment): bool
    {
        return $user->can('delete', $environment->team);
    }
}
