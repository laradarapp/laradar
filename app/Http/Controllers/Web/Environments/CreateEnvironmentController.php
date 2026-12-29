<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environments;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeamResource;
use App\Models\Team;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
#[Authorize('createEnvironment', 'team')]
final class CreateEnvironmentController extends Controller
{
    #[Get('/teams/{team}/environments/create', name: 'environments.create')]
    public function __invoke(Team $team): Response
    {
        return Inertia::render('Environments/Create', [
            'team' => new TeamResource($team),
        ]);
    }
}
