<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environments;

use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Spatie\RouteAttributes\Attributes\Get;

/**
 * The list of one team, from before Home listed those of all teams.
 */
#[Middleware('auth')]
#[Authorize('view', 'team')]
final class ListEnvironmentsController extends Controller
{
    #[Get('/teams/{team}/environments', name: 'environments.index')]
    public function __invoke(Team $team): RedirectResponse
    {
        return to_route('home');
    }
}
