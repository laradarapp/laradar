<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Returns only if the team has an owner besides this user. Call it after locking the row of the team: two owners could
 * otherwise each count the other, and both go.
 */
final class RequireAnotherOwnerAction
{
    /**
     * @throws ValidationException
     */
    public function __invoke(Team $team, User $user): void
    {
        $hasAnotherOwner = $team->users()
            ->wherePivot('role', TeamRole::Owner->value)
            ->whereKeyNot($user->getKey())
            ->exists();

        if (! $hasAnotherOwner) {
            throw ValidationException::withMessages([
                'member' => 'A team needs at least one owner. Make somebody else an owner first.',
            ]);
        }
    }
}
