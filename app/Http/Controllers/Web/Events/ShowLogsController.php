<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Events;

use App\Actions\Events\BuildEventPageAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\ShowEventsRequest;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\Events\LogLineResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use App\Services\ClickHouse\Definitions\LogDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
final class ShowLogsController extends Controller
{
    #[Get('/environments/{environment}/logs', name: 'environments.logs')]
    public function __invoke(
        ShowEventsRequest $request,
        Environment $environment,
        LogDefinition $definition,
        BuildEventPageAction $buildEventPage,
    ): Response {
        return Inertia::render('Events/Logs', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            // The choices of the page.
            'levels' => LogDefinition::LEVELS,
            ...$buildEventPage(
                EventScope::forEnvironment($environment),
                $definition,
                $request->toDto($definition),
                LogLineResource::class,
            ),
        ]);
    }
}
