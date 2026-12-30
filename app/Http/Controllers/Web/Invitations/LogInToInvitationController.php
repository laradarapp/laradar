<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invitations;

use App\Actions\Auth\LoginAction;
use App\Actions\Auth\SignInAction;
use App\Actions\Teams\AcceptInvitationAction;
use App\Actions\Teams\FindCurrentTeamAction;
use App\Actions\Teams\FindInvitationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invitations\LogInToInvitationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('guest')]
final class LogInToInvitationController extends Controller
{
    #[Post('/invitations/{token}/login', name: 'invitations.login')]
    public function __invoke(
        LogInToInvitationRequest $request,
        string $token,
        FindInvitationAction $findInvitation,
        LoginAction $login,
        SignInAction $signIn,
        AcceptInvitationAction $acceptInvitation,
    ): RedirectResponse {
        $invitation = $findInvitation($token);

        if ($invitation === null) {
            return to_route('invitations.show', $token);
        }

        $user = $login($request->toDto($invitation->email));

        if (! $signIn($user, $request->session(), $invitation->id)) {
            // TwoFactorController goes on from here.
            return to_route('two-factor');
        }

        $team = $acceptInvitation($invitation->id, $user);

        if ($team === null) {
            Inertia::flash('notice', 'You are logged in, but the invitation no longer works.');
        } else {
            $request->session()->put(FindCurrentTeamAction::SESSION_KEY, $team->id);
        }

        return to_route('home');
    }
}
