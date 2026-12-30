<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\ChangePasswordDto;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;

/**
 * Stores a new password, which ends the sessions of the user. The own session of somebody who is signed in goes on only
 * if this is given the guard's own user object: the middleware remembers the password hash of that one.
 */
final readonly class ChangePasswordAction
{
    public function __construct(private PasswordBroker $passwords) {}

    public function __invoke(User $user, ChangePasswordDto $dto): void
    {
        DB::transaction(function () use ($user, $dto): void {
            $user->update(['password' => $dto->password]);
            // A reset link from before must not undo this.
            $this->passwords->deleteToken($user);
        });
    }
}
