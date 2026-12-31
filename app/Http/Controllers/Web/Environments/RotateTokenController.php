<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environments;

use App\Actions\Environments\RotateTokenAction;
use App\Http\Controllers\Controller;
use App\Models\Environment;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('auth')]
#[Authorize('update', 'environment')]
final class RotateTokenController extends Controller
{
    #[Post('/environments/{environment}/token', name: 'environments.token.rotate')]
    public function __invoke(Environment $environment, #[CurrentUser] User $user, RotateTokenAction $rotateToken): RedirectResponse
    {
        $rotateToken($environment, $user);

        Inertia::flash('notice', 'The token is rotated. Give the app the new one, as described below the token.');

        return to_route('environments.settings', $environment);
    }
}
