<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Actions\Auth\LimitAttemptsAction;
use App\Actions\Auth\SendResetLinkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

use function Illuminate\Support\defer;

#[Middleware('guest')]
final class ForgotPasswordController extends Controller
{
    #[Post('/forgot-password', name: 'password.email')]
    public function __invoke(
        ForgotPasswordRequest $request,
        LimitAttemptsAction $limitAttempts,
        SendResetLinkAction $sendResetLink,
    ): RedirectResponse {
        $limitAttempts("forgot-password:{$request->ip()}", 'email');

        // After the response. Before it, the time taken would tell whether the address has an account.
        $dto = $request->toDto();
        defer(fn () => $sendResetLink($dto));

        Inertia::flash('notice', 'If that address belongs to an account, a link to choose a new password is on its way.');

        return to_route('password.request');
    }
}
