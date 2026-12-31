<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Events;

use App\Actions\Events\BuildGroupPageAction;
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
use Spatie\RouteAttributes\Attributes\Where;

#[Middleware('auth')]
final class ShowRequestGroupController extends Controller
{
    #[Get('/environments/{environment}/requests/{group}', name: 'environments.requests.group')]
    #[Where('group', '[0-9a-f]{32}')]
    public function __invoke(
        ShowEventsRequest $request,
        Environment $environment,
        string $group,
        RequestDefinition $definition,
        BuildGroupPageAction $buildGroupPage,
    ): Response {
        return Inertia::render('Events/Group', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            'type' => 'requests',
            ...$buildGroupPage(EventScope::forEnvironment($environment), $definition, $request->toGroupDto($definition, $group)),
        ]);
    }
}
