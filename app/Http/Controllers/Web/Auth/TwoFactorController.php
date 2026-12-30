<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Actions\Auth\FindPendingLoginAction;
use App\Actions\Auth\VerifyTwoFactorAction;
use App\Actions\Teams\AcceptInvitationAction;
use App\Actions\Teams\FindCurrentTeamAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorRequest;
use Illuminate\Container\Attributes\Auth;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('guest')]
final class TwoFactorController extends Controller
{
    #[Post('/two-factor', name: 'two-factor.store')]
    public function __invoke(
        TwoFactorRequest $request,
        #[Auth] StatefulGuard $guard,
        FindPendingLoginAction $findPendingLogin,
        VerifyTwoFactorAction $verifyTwoFactor,
        AcceptInvitationAction $acceptInvitation,
    ): RedirectResponse {
        $pending = $findPendingLogin($request->session());

        if ($pending === null) {
            return to_route('login');
        }

        $verifyTwoFactor($pending->user, $request->toDto());

        $request->session()->forget(FindPendingLoginAction::SESSION_KEY);
        // Also gives the session a new id.
        $guard->login($pending->user);

        if ($pending->invitationId === null) {
            return redirect()->intended('/');
        }

        $team = $acceptInvitation($pending->invitationId, $pending->user);

        if ($team === null) {
            Inertia::flash('notice', 'You are logged in, but the invitation no longer works.');
        } else {
            $request->session()->put(FindCurrentTeamAction::SESSION_KEY, $team->id);
        }

        return to_route('home');
    }
}
