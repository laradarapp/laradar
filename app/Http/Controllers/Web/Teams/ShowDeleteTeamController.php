<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Teams;

use App\Http\Controllers\Controller;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\TeamResource;
use App\Models\Team;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
#[Authorize('delete', 'team')]
final class ShowDeleteTeamController extends Controller
{
    #[Get('/teams/{team}/delete', name: 'teams.delete')]
    public function __invoke(Team $team): Response
    {
        return Inertia::render('Teams/Delete', [
            'team' => new TeamResource($team),
            'environments' => EnvironmentResource::collection(
                $team->environments()->orderBy('name')->orderBy('classification')->get(),
            ),
            'members' => $team->users()->count(),
            // Those that still work.
            'invitations' => $team->invitations()->where('expires_at', '>', now())->count(),
        ]);
    }
}
