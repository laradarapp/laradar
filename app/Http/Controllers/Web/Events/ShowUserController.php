<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Events;

use App\Actions\Events\BuildUserPageAction;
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

/**
 * The page of one user, whose address holds the hash of the id. An id can be an email address, or have a slash in it.
 */
#[Middleware('auth')]
final class ShowUserController extends Controller
{
    #[Get('/environments/{environment}/users/{group}', name: 'environments.users.show')]
    #[Where('group', '[0-9a-f]{32}')]
    public function __invoke(
        ShowEventsRequest $request,
        Environment $environment,
        string $group,
        BuildUserPageAction $buildUserPage,
    ): Response {
        return Inertia::render('Events/User', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            ...$buildUserPage(
                EventScope::forEnvironment($environment),
                $request->toUserDto($group),
                $request->exceptionsPage(),
            ),
        ]);
    }
}
