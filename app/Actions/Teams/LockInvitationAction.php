<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\TeamInvitation;

/**
 * Locks an invitation, and its team before it. Call it in a transaction.
 *
 * The lock of the invitation is what lets it work only once. That of the team is for two other things: everything that
 * changes who is in a team takes its locks in this order, so that no two of them wait for each other, and joining comes
 * wholly before or after a new invitation of the same address, which checks the members and replaces this one.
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
