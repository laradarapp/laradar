<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\ChangePasswordDto;
use App\DTOs\Auth\ResetPasswordDto;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;

/**
 * Stores a new password for the holder of a reset link. It signs nobody in, so two-factor login is still asked for.
 */
final readonly class ResetPasswordAction
{
    public function __construct(private PasswordBroker $passwords, private ChangePasswordAction $changePassword) {}

    /**
     * @return bool false when the link does not work, without saying why
     */
    public function __invoke(ResetPasswordDto $dto): bool
    {
        return DB::transaction(function () use ($dto): bool {
            // Two submissions at once would otherwise both find the token.
            User::query()->where('email', $dto->email)->lockForUpdate()->first();

            $status = $this->passwords->reset(
                ['email' => $dto->email, 'token' => $dto->token, 'password' => $dto->password],
                fn (User $user) => ($this->changePassword)($user, new ChangePasswordDto($dto->password)),
            );

            return $status === PasswordBroker::PASSWORD_RESET;
        });
    }
}
