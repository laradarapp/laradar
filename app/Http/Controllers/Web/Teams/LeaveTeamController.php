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

#[Middleware('auth')]
#[Authorize('view', 'team')]
final class LeaveTeamController extends Controller
{
    #[Delete('/teams/{team}/membership', name: 'membership.destroy')]
    public function __invoke(Team $team, #[CurrentUser] User $user, RemoveMemberAction $removeMember): RedirectResponse
    {
        $removeMember($team, $user);

        Inertia::flash('notice', "You have left {$team->name}.");

        return to_route('home');
    }
}
