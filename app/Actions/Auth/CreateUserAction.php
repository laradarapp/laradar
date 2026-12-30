<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\CreateUserDto;
use App\Enums\TeamRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates a user together with a team they own.
 */
final class CreateUserAction
{
    public function __invoke(CreateUserDto $dto): User
    {
        return DB::transaction(function () use ($dto): User {
            $user = User::create([
                'name' => $dto->name,
                'email' => $dto->email,
                'password' => $dto->password,
            ]);

            $user->teams()->create(['name' => $dto->teamName], ['role' => TeamRole::Owner->value, 'joined_at' => now()]);

            return $user;
        });
    }
}
