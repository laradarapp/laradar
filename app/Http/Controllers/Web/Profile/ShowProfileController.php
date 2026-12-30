<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Profile;

use App\Actions\Teams\FindCurrentTeamAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\TeamResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
final class ShowProfileController extends Controller
{
    #[Get('/profile', name: 'profile.show')]
    public function __invoke(Request $request, #[CurrentUser] User $user, FindCurrentTeamAction $findCurrentTeam): Response
    {
        $team = $findCurrentTeam($user, $request->session());

        return Inertia::render('Profile/Show', [
            'team' => $team === null ? null : new TeamResource($team),
            'profile' => $user->only('name', 'email'),
        ]);
    }
}
