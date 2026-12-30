<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Teams\CreateTeamAction;
use App\DTOs\Auth\CreateUserDto;
use App\DTOs\Teams\CreateTeamDto;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates a user together with a team they own.
 */
final readonly class CreateUserAction
{
    public function __construct(private CreateTeamAction $createTeam) {}

    public function __invoke(CreateUserDto $dto): User
    {
        return DB::transaction(function () use ($dto): User {
            $user = User::create([
                'name' => $dto->name,
                'email' => $dto->email,
                'password' => $dto->password,
            ]);

            ($this->createTeam)($user, new CreateTeamDto($dto->teamName));

            return $user;
        });
    }
}
