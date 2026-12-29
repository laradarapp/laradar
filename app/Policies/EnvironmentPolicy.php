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
}
