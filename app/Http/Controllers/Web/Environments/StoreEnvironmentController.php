<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environments;

use App\Actions\Environments\CreateEnvironmentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Environments\StoreEnvironmentRequest;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('auth')]
#[Authorize('createEnvironment', 'team')]
final class StoreEnvironmentController extends Controller
{
    #[Post('/teams/{team}/environments', name: 'environments.store')]
    public function __invoke(
        StoreEnvironmentRequest $request,
        Team $team,
        CreateEnvironmentAction $createEnvironment,
    ): RedirectResponse {
        return to_route('environments.settings', $createEnvironment($team, $request->toDto()));
    }
}
