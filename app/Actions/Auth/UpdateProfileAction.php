<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\UpdateProfileDto;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;

final readonly class UpdateProfileAction
{
    public function __construct(private PasswordBroker $passwords) {}

    /**
     * A change of address makes earlier reset links useless. They are found by address, so one that somebody else asked
     * for while they had the new address would otherwise open this account.
     */
    public function __invoke(User $user, UpdateProfileDto $dto): void
    {
        DB::transaction(function () use ($user, $dto): void {
            if ($dto->email !== $user->email) {
                $this->passwords->deleteToken($user);
            }

            $user->update(['name' => $dto->name, 'email' => $dto->email]);

            if ($user->wasChanged('email')) {
                $this->passwords->deleteToken($user);
            }
        });
    }
}
