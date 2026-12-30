<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Actions\Auth\LoginAction;
use App\Actions\Auth\SignInAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('guest')]
final class LoginController extends Controller
{
    #[Post('/login', name: 'login.store')]
    public function __invoke(LoginRequest $request, LoginAction $login, SignInAction $signIn): RedirectResponse
    {
        $isSignedIn = $signIn($login($request->toDto()), $request->session());

        return $isSignedIn ? redirect()->intended('/') : to_route('two-factor');
    }
}
