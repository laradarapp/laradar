<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\TeamInvitation;

/**
 * Locks an invitation, and the team before it like everything that changes who is in a team. Call it in a transaction.
 */
final class LockInvitationAction
{
    /**
     * @return TeamInvitation|null null when it stopped working in the meantime
     */
    public function __invoke(int $invitationId): ?TeamInvitation
    {
        $teamId = TeamInvitation::query()->whereKey($invitationId)->value('team_id');
        $team = Team::query()->lockForUpdate()->find($teamId);

        // Its own lock too, because revoking takes only that one.
        return $team?->invitations()->where('expires_at', '>', now())->lockForUpdate()->find($invitationId)?->setRelation('team', $team);
    }
}
