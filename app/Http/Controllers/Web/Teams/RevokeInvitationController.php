<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Teams;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\TeamInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Delete;
use Spatie\RouteAttributes\Attributes\ScopeBindings;

#[Middleware('auth')]
#[Authorize('manageMembers', 'team')]
final class RevokeInvitationController extends Controller
{
    #[Delete('/teams/{team}/invitations/{invitation}', name: 'invitations.destroy')]
    #[ScopeBindings]
    public function __invoke(Team $team, TeamInvitation $invitation): RedirectResponse
    {
        // Somebody may have joined with it since the route found it, and then nothing was revoked.
        abort_if($team->invitations()->whereKey($invitation->id)->delete() === 0, 404);

        Inertia::flash('notice', "The invitation of {$invitation->email} no longer works.");

        return to_route('members.index', $team);
    }
}
