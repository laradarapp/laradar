<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environments;

use App\Http\Controllers\Controller;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
#[Authorize('delete', 'environment')]
final class ShowDeleteEnvironmentController extends Controller
{
    #[Get('/environments/{environment}/delete', name: 'environments.delete')]
    public function __invoke(Environment $environment): Response
    {
        return Inertia::render('Environments/Delete', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
        ]);
    }
}
