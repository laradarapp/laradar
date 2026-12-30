<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Lets a user join a team by an invitation, which is then used up.
 */
final readonly class AcceptInvitationAction
{
    public function __construct(private LockInvitationAction $lockInvitation) {}

    /**
     * @return Team|null null when the invitation no longer works, or is for another address
     */
    public function __invoke(int $invitationId, User $user): ?Team
    {
        return DB::transaction(function () use ($invitationId, $user): ?Team {
            $invitation = ($this->lockInvitation)($invitationId);

            if ($invitation === null || $invitation->email !== $user->email) {
                return null;
            }

            $team = $invitation->team;

            // Who took over the invited address may be in the team already, and must not lose a role by this.
            if (! $team->users()->whereKey($user->id)->exists()) {
                $team->users()->attach($user, ['role' => $invitation->role->value, 'joined_at' => now()]);
            }

            $invitation->delete();

            return $team;
        });
    }
}
