<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\PendingLoginDto;
use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * Finds who gave the right password in this session and still owes a two-factor code. SignInAction stores it.
 */
final class FindPendingLoginAction
{
    public const string SESSION_KEY = 'pending_login';

    private const int VALID_SECONDS = 600;

    /**
     * @return PendingLoginDto|null null also after ten minutes, a change of the password, or the end of two-factor login
     */
    public function __invoke(Session $session): ?PendingLoginDto
    {
        $pending = $session->get(self::SESSION_KEY);

        if ($pending === null) {
            return null;
        }

        $user = User::query()->find($pending['user_id']);
        $isValid = $user !== null
            && $user->two_factor_confirmed_at !== null
            && now()->getTimestamp() - $pending['at'] <= self::VALID_SECONDS
            && hash_equals($pending['password'], hash('sha256', $user->password));

        if (! $isValid) {
            $session->forget(self::SESSION_KEY);

            return null;
        }

        return new PendingLoginDto($user, $pending['invitation_id']);
    }
}
