<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Teams;

use App\Actions\Teams\RemoveMemberAction;
use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Delete;
use Spatie\RouteAttributes\Attributes\ScopeBindings;

#[Middleware('auth')]
#[Authorize('manageMembers', 'team')]
final class RemoveMemberController extends Controller
{
    #[Delete('/teams/{team}/members/{user}', name: 'members.destroy')]
    #[ScopeBindings]
    public function __invoke(
        Team $team,
        User $user,
        #[CurrentUser] User $currentUser,
        RemoveMemberAction $removeMember,
    ): RedirectResponse {
        $removeMember($team, $user);

        Inertia::flash('notice', "{$user->name} is removed from {$team->name}.");

        // Owners who removed themselves can no longer open the team.
        return $user->is($currentUser) ? to_route('home') : to_route('members.index', $team);
    }
}
