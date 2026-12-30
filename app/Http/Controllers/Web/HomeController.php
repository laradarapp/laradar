<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
final class HomeController extends Controller
{
    #[Get('/', name: 'home')]
    public function __invoke(#[CurrentUser] User $user): Response|RedirectResponse
    {
        $team = $user->teams()->oldest('teams.id')->first();

        return $team === null
            ? Inertia::render('Teams/Create', ['team' => null])
            : to_route('environments.index', $team);
    }
}
