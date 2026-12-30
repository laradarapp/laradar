<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Events;

use App\Actions\Events\BuildOverviewAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\ShowEventsRequest;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use App\Services\ClickHouse\Definitions\RequestDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
final class ShowOverviewController extends Controller
{
    #[Get('/environments/{environment}/overview', name: 'environments.overview')]
    public function __invoke(
        ShowEventsRequest $request,
        Environment $environment,
        RequestDefinition $definition,
        BuildOverviewAction $buildOverview,
    ): Response {
        return Inertia::render('Events/Overview', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            ...$buildOverview(EventScope::forEnvironment($environment), $request->toDto($definition)),
        ]);
    }
}
