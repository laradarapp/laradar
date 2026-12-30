<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Events;

use App\Actions\Events\ListRecentRequestsAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\RequestEventResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
#[Authorize('view', 'environment')]
final class ShowRequestsController extends Controller
{
    #[Get('/environments/{environment}/requests', name: 'environments.requests')]
    public function __invoke(Environment $environment, ListRecentRequestsAction $listRecentRequests): Response
    {
        try {
            $requests = RequestEventResource::collection($listRecentRequests(EventScope::forEnvironment($environment)));
        } catch (ClickHouseException $exception) {
            // The page says so. An empty list would read as "no traffic".
            report($exception);
            $requests = null;
        }

        return Inertia::render('Events/Requests', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            'requests' => $requests,
        ]);
    }
}
