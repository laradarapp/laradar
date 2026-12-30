<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Turns two-factor login on, once a code shows that the authenticator app has the new secret.
 */
final readonly class ConfirmTwoFactorAction
{
    public function __construct(
        private LimitAttemptsAction $limitAttempts,
        private FindCodeStepAction $findCodeStep,
        private MakeRecoveryCodesAction $makeRecoveryCodes,
    ) {}

    /**
     * @return list<string> the recovery codes
     *
     * @throws ValidationException
     */
    public function __invoke(User $user, #[SensitiveParameter] string $code): array
    {
        $key = "two-factor:{$user->id}";
        ($this->limitAttempts)($key, 'code');

        $codes = DB::transaction(function () use ($user, $code): ?array {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            // A second confirmation would replace the codes that the first one showed.
            $step = $user->two_factor_confirmed_at === null ? ($this->findCodeStep)($user, $code) : null;

            if ($step === null) {
                return null;
            }

            // The step too: the code that was just typed must not log in.
            $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step]);

            return ($this->makeRecoveryCodes)($user);
        });

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'That code is wrong. Type the one that your app shows now.']);
        }

        $this->limitAttempts->clear($key);

        return $codes;
    }
}
