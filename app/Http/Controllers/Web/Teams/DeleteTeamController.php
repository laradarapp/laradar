<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Teams;

use App\Actions\Auth\ConfirmPasswordAction;
use App\Actions\Teams\DeleteTeamAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teams\DeleteTeamRequest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Delete;

#[Middleware('auth')]
#[Authorize('delete', 'team')]
final class DeleteTeamController extends Controller
{
    #[Delete('/teams/{team}', name: 'teams.destroy')]
    public function __invoke(
        DeleteTeamRequest $request,
        Team $team,
        #[CurrentUser] User $user,
        ConfirmPasswordAction $confirmPassword,
        DeleteTeamAction $deleteTeam,
    ): RedirectResponse {
        $confirmPassword($user, $request->validated('password'), 'password');
        $deleteTeam($team);

        // The same whether or not ClickHouse could be asked.
        Inertia::flash('notice', "{$team->name} is deleted. Removing its events from storage can take up to 90 days.");

        return to_route('home');
    }
}
