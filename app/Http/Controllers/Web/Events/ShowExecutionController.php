<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Events;

use App\Actions\Events\BuildExecutionPageAction;
use App\DTOs\Events\ExecutionIdDto;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\ShowEventsRequest;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use App\Services\ClickHouse\EventScope;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Where;

#[Middleware('auth')]
final class ShowExecutionController extends Controller
{
    #[Get('/environments/{environment}/executions/{execution}', name: 'environments.executions.show')]
    #[Where('execution', ExecutionIdDto::PATTERN)]
    public function __invoke(
        ShowEventsRequest $request,
        Environment $environment,
        string $execution,
        BuildExecutionPageAction $buildExecutionPage,
    ): Response {
        return Inertia::render('Events/Execution', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            ...$buildExecutionPage(
                EventScope::forEnvironment($environment),
                $execution,
                $request->period(),
                $request->window(),
                $request->openException('[0-9a-f]{32}') ?? $request->openLine(),
            ),
        ]);
    }
}
