<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\TwoFactorDto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Returns only for a right code, and uses it up.
 */
final readonly class VerifyTwoFactorAction
{
    /**
     * Wrong codes of an app in a day. Three of a million codes are right at any moment, so with five a minute alone somebody
     * would guess one in about 46 days. With 20 a day it takes 45 years.
     */
    private const int WRONG_CODES = 20;

    private const int DAY_IN_SECONDS = 86_400;

    public function __construct(
        private LimitAttemptsAction $limitAttempts,
        private FindCodeStepAction $findCodeStep,
        private HashRecoveryCodeAction $hashRecoveryCode,
    ) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(User $user, TwoFactorDto $dto): void
    {
        $field = $dto->isRecoveryCode ? 'recovery_code' : 'code';
        // By account: a new session or address must not give new attempts. Counted outside the transaction, which would
        // otherwise take the count back when it fails.
        $key = "two-factor:{$user->id}";
        ($this->limitAttempts)($key, $field);
        $dailyKey = "two-factor-day:{$user->id}";

        // Recovery codes are too long to guess, and are the way in once this is reached.
        if (! $dto->isRecoveryCode) {
            ($this->limitAttempts)(
                $dailyKey, $field, self::WRONG_CODES, self::DAY_IN_SECONDS,
                'Too many wrong codes for this account today. Use a recovery code, or try again in',
            );
        }

        $isRight = DB::transaction(function () use ($user, $dto): bool {
            // Two requests with the same code would otherwise both find it unused.
            $user = User::query()->lockForUpdate()->find($user->id);

            if ($user?->two_factor_confirmed_at === null) {
                return false;
            }

            return $dto->isRecoveryCode ? $this->useRecoveryCode($user, $dto->code) : $this->useCode($user, $dto->code);
        });

        if (! $isRight) {
            throw ValidationException::withMessages([$field => 'That code is wrong or was already used.']);
        }

        $this->limitAttempts->clear($key);

        // Not cleared, or every login of the owner would give somebody else who knows the password a new day.
        if (! $dto->isRecoveryCode) {
            $this->limitAttempts->takeBack($dailyKey, self::DAY_IN_SECONDS);
        }
    }

    private function useCode(User $user, #[SensitiveParameter] string $code): bool
    {
        $step = ($this->findCodeStep)($user, $code);

        return $step !== null && $user->forceFill(['two_factor_last_step' => $step])->save();
    }

    private function useRecoveryCode(User $user, #[SensitiveParameter] string $code): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];
        $unused = array_values(array_diff($codes, [($this->hashRecoveryCode)($code)]));

        return count($unused) < count($codes) && $user->forceFill(['two_factor_recovery_codes' => $unused])->save();
    }
}
