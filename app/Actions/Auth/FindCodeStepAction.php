<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Log;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

/**
 * Finds the 30 seconds that a code of the authenticator app belongs to. Store it as the user's last step, under the lock
 * of their row, or the code could be used again.
 */
final readonly class FindCodeStepAction
{
    private const int SECONDS = 30;

    /** How many steps a clock may be wrong, either way. */
    private const int WINDOW = 1;

    public function __construct(private Google2FA $google2fa) {}

    /**
     * @return int|null null for a wrong code, and for one not newer than the last one used
     */
    public function __invoke(User $user, #[SensitiveParameter] string $code): ?int
    {
        try {
            $secret = $user->getAttribute('two_factor_secret');
        } catch (DecryptException) {
            Log::error("The two-factor secret of user {$user->id} cannot be decrypted, so their codes are refused. "
                .'Was APP_KEY changed? Recovery codes still work.');

            return null;
        }

        if ($secret === null) {
            return null;
        }

        $step = $this->google2fa->verifyKeyNewer(
            $secret,
            $code,
            $user->two_factor_last_step ?? 0,
            self::WINDOW,
            // Its own default does not follow the clock of the tests.
            intdiv(now()->getTimestamp(), self::SECONDS),
        );

        return $step === false ? null : (int) $step;
    }
}
