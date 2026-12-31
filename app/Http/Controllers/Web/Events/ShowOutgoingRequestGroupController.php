<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Events;

use App\Actions\Events\BuildGroupPageAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\ShowEventsRequest;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use App\Services\ClickHouse\Definitions\OutgoingRequestDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Where;

#[Middleware('auth')]
final class ShowOutgoingRequestGroupController extends Controller
{
    #[Get('/environments/{environment}/outgoing-requests/{group}', name: 'environments.outgoing-requests.group')]
    #[Where('group', '[0-9a-f]{32}')]
    public function __invoke(
        ShowEventsRequest $request,
        Environment $environment,
        string $group,
        OutgoingRequestDefinition $definition,
        BuildGroupPageAction $buildGroupPage,
    ): Response {
        return Inertia::render('Events/Group', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            'type' => 'outgoing-requests',
            ...$buildGroupPage(EventScope::forEnvironment($environment), $definition, $request->toGroupDto($definition, $group)),
        ]);
    }
}
