<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\ChangePasswordDto;
use App\DTOs\Auth\ResetPasswordDto;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Timebox;

/**
 * Stores a new password for the holder of a reset link. It signs nobody in, so two-factor login is still asked for.
 */
final readonly class ResetPasswordAction
{
    /**
     * Only an address with an account and an open link costs a check of a hash, which takes a few hundred milliseconds.
     * Every refusal takes this long, so that its time does not tell whether there is an account.
     */
    private const int REFUSAL_MICROSECONDS = 1_000_000;

    public function __construct(private PasswordBroker $passwords, private ChangePasswordAction $changePassword) {}

    /**
     * @return bool false when the link does not work, without saying why
     */
    public function __invoke(ResetPasswordDto $dto): bool
    {
        return (new Timebox)->call(function (Timebox $timebox) use ($dto): bool {
            // Without a lock: waiting for the row of a user would tell that there is one, and with wrong links anybody
            // could keep it locked. For the same reason the wait is out here, and not in the transaction.
            $user = $this->passwords->getUser(['email' => $dto->email]);

            if ($user === null || ! $this->passwords->tokenExists($user, $dto->token) || ! $this->reset($dto)) {
                return false;
            }

            $timebox->returnEarly();

            return true;
        }, self::REFUSAL_MICROSECONDS);
    }

    private function reset(ResetPasswordDto $dto): bool
    {
        return DB::transaction(function () use ($dto): bool {
            // Two submissions at once would otherwise both find the token. This looks for it again.
            User::query()->where('email', $dto->email)->lockForUpdate()->first();

            $status = $this->passwords->reset(
                ['email' => $dto->email, 'token' => $dto->token, 'password' => $dto->password],
                fn (User $user) => ($this->changePassword)($user, new ChangePasswordDto($dto->password)),
            );

            return $status === PasswordBroker::PASSWORD_RESET;
        });
    }
}
