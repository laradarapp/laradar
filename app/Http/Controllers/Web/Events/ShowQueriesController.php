<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Events;

use App\Actions\Events\BuildEventPageAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\ShowEventsRequest;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\Events\QueryResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use App\Services\ClickHouse\Definitions\QueryDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
final class ShowQueriesController extends Controller
{
    #[Get('/environments/{environment}/queries', name: 'environments.queries')]
    public function __invoke(
        ShowEventsRequest $request,
        Environment $environment,
        QueryDefinition $definition,
        BuildEventPageAction $buildEventPage,
    ): Response {
        return Inertia::render('Events/Queries', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            ...$buildEventPage(
                EventScope::forEnvironment($environment),
                $definition,
                $request->toDto($definition),
                QueryResource::class,
            ),
        ]);
    }
}
