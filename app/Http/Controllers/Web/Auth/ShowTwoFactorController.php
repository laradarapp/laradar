<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Actions\Auth\FindPendingLoginAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('guest')]
final class ShowTwoFactorController extends Controller
{
    #[Get('/two-factor', name: 'two-factor')]
    public function __invoke(Request $request, FindPendingLoginAction $findPendingLogin): Response|RedirectResponse
    {
        return $findPendingLogin($request->session()) === null ? to_route('login') : Inertia::render('Auth/TwoFactor');
    }
}
