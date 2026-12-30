<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\DTOs\Teams\CreateTeamDto;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates a team that the user owns.
 */
final class CreateTeamAction
{
    public function __invoke(User $user, CreateTeamDto $dto): Team
    {
        // A team without an owner could never get one.
        return DB::transaction(fn (): Team => $user->teams()->create(
            ['name' => $dto->name],
            ['role' => TeamRole::Owner->value, 'joined_at' => now()],
        ));
    }
}
