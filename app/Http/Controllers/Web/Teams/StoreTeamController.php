<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Teams;

use App\Actions\Teams\CreateTeamAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teams\StoreTeamRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('auth')]
final class StoreTeamController extends Controller
{
    #[Post('/teams', name: 'teams.store')]
    public function __invoke(StoreTeamRequest $request, #[CurrentUser] User $user, CreateTeamAction $createTeam): RedirectResponse
    {
        $team = $createTeam($user, $request->toDto());

        Inertia::flash('notice', "{$team->name} is created. You are its owner.");

        return to_route('members.index', $team);
    }
}
