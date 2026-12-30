<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\UpdateProfileDto;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class UpdateProfileAction
{
    public function __construct(private PasswordBroker $passwords) {}

    /**
     * A change of address makes earlier reset links useless. They are found by address, so one that somebody else asked
     * for while they had the new address would otherwise open this account.
     *
     * @throws ValidationException if another account got the address since the form was checked
     */
    public function __invoke(User $user, UpdateProfileDto $dto): void
    {
        try {
            DB::transaction(function () use ($user, $dto): void {
                // The user before the token, as a reset does, or the two could wait for each other.
                User::query()->whereKey($user->id)->lockForUpdate()->value('id');

                if ($dto->email !== $user->email) {
                    $this->passwords->deleteToken($user);
                }

                $user->update(['name' => $dto->name, 'email' => $dto->email]);

                if ($user->wasChanged('email')) {
                    $this->passwords->deleteToken($user);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => 'email'])]);
        }
    }
}
