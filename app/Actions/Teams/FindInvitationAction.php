<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Models\TeamInvitation;
use SensitiveParameter;

/**
 * Finds the invitation of a link, for a page or a check. It takes no lock, so AcceptInvitationAction looks again.
 */
final class FindInvitationAction
{
    /**
     * @return TeamInvitation|null null for a link that was used, revoked or cut off, or is older than seven days, alike
     */
    public function __invoke(#[SensitiveParameter] string $token): ?TeamInvitation
    {
        return TeamInvitation::query()
            ->with(['team', 'inviter'])
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->first();
    }
}
