<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Container\Attributes\Auth;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;

/**
 * What follows a right password, wherever it was given. Nothing else may sign in after a password, or it would skip the
 * two-factor code.
 */
final readonly class SignInAction
{
    public function __construct(#[Auth] private StatefulGuard $guard) {}

    /**
     * @param  int|null  $invitationId  an invitation to accept once the code is right. Not its token, which is a secret
     * @return bool whether the user is signed in. Otherwise they still owe a code, and the session remembers who they are
     */
    public function __invoke(User $user, Session $session, ?int $invitationId = null): bool
    {
        if ($user->two_factor_confirmed_at === null) {
            $session->forget(FindPendingLoginAction::SESSION_KEY);
            // Also gives the session a new id.
            $this->guard->login($user);

            return true;
        }

        $session->put(FindPendingLoginAction::SESSION_KEY, [
            'user_id' => $user->id,
            'at' => now()->getTimestamp(),
            'password' => hash('sha256', $user->password),
            'invitation_id' => $invitationId,
        ]);
        $session->regenerate(destroy: true);

        return false;
    }
}
