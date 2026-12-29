<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Container\Attributes\Auth;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('auth')]
final class LogoutController extends Controller
{
    #[Post('/logout', name: 'logout')]
    public function __invoke(Request $request, #[Auth] StatefulGuard $guard): RedirectResponse
    {
        $guard->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Kept in the session until the login page, so it must come after the old session is discarded.
        Inertia::clearHistory();

        return to_route('login');
    }
}
