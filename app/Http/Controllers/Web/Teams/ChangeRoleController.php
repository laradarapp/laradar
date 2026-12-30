<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Teams;

use App\Actions\Teams\ChangeRoleAction;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teams\ChangeRoleRequest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Put;
use Spatie\RouteAttributes\Attributes\ScopeBindings;

#[Middleware('auth')]
#[Authorize('manageMembers', 'team')]
final class ChangeRoleController extends Controller
{
    #[Put('/teams/{team}/members/{user}', name: 'members.update')]
    #[ScopeBindings]
    public function __invoke(ChangeRoleRequest $request, Team $team, User $user, ChangeRoleAction $changeRole): RedirectResponse
    {
        $dto = $request->toDto();
        $changeRole($team, $user, $dto);

        Inertia::flash('notice', "{$user->name} is now ".($dto->role === TeamRole::Owner ? 'an owner.' : 'a member.'));

        return to_route('members.index', $team);
    }
}
