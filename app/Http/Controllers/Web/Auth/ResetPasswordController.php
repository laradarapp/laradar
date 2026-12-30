<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Actions\Auth\LimitAttemptsAction;
use App\Actions\Auth\ResetPasswordAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('guest')]
final class ResetPasswordController extends Controller
{
    /**
     * @throws ValidationException
     */
    #[Post('/reset-password', name: 'password.update')]
    public function __invoke(
        ResetPasswordRequest $request,
        LimitAttemptsAction $limitAttempts,
        ResetPasswordAction $resetPassword,
    ): RedirectResponse {
        $limitAttempts("reset-password:{$request->ip()}", 'email');

        if (! $resetPassword($request->toDto())) {
            throw ValidationException::withMessages(['email' => ResetPasswordRequest::LINK_REFUSED]);
        }

        Inertia::flash('notice', 'Your password is changed. Log in with the new one.');

        return to_route('login');
    }
}
