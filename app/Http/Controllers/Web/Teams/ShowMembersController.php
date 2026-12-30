<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Teams;

use App\Actions\Teams\FindCurrentTeamAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\InvitationResource;
use App\Http\Resources\MemberResource;
use App\Http\Resources\TeamResource;
use App\Models\Team;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
#[Authorize('view', 'team')]
final class ShowMembersController extends Controller
{
    #[Get('/teams/{team}/members', name: 'members.index')]
    public function __invoke(Request $request, #[CurrentUser] User $user, Team $team): Response
    {
        $request->session()->put(FindCurrentTeamAction::SESSION_KEY, $team->id);

        $canManage = $user->can('manageMembers', $team);

        return Inertia::render('Teams/Members', [
            'team' => new TeamResource($team),
            'can_manage' => $canManage,
            // Those who joined before the date was recorded come first.
            'members' => MemberResource::collection(
                $team->users()->orderByRaw('team_user.joined_at nulls first')->orderBy('users.id')->get(),
            ),
            // With their links, so for owners only.
            ...$canManage ? ['invitations' => InvitationResource::collection(
                $team->invitations()->with('inviter')->where('expires_at', '>', now())->latest('id')->get(),
            )] : [],
        ]);
    }
}
