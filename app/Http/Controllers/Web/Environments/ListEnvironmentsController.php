<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environments;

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
#[Authorize('view', 'team')]
final class ListEnvironmentsController extends Controller
{
    #[Get('/teams/{team}/environments', name: 'environments.index')]
    public function __invoke(Team $team): Response
    {
        return Inertia::render('Environments/Index', [
            'team' => new TeamResource($team),
            'environments' => EnvironmentResource::collection(
                $team->environments()->orderBy('name')->orderBy('classification')->get(),
            ),
        ]);
    }
}
