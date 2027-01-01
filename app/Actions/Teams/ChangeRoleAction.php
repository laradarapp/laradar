<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\DTOs\Teams\ChangeRoleDto;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ChangeRoleAction
{
    public function __construct(private RequireAnotherOwnerAction $requireAnotherOwner) {}

    /**
     * @throws ValidationException if the team would be left without an owner
     */
    public function __invoke(Team $team, User $member, ChangeRoleDto $dto): void
    {
        DB::transaction(function () use ($team, $member, $dto): void {
            $team = Team::query()->lockForUpdate()->findOrFail($team->id);
            // They may have left while this waited.
            $team->users()->findOrFail($member->id);

            if ($dto->role !== TeamRole::Owner) {
                ($this->requireAnotherOwner)($team, $member);
            }

            $team->users()->updateExistingPivot($member, ['role' => $dto->role->value]);

            if ($dto->role !== TeamRole::Owner) {
                // They may have kept the link of one, and could join by it as an owner again.
                $team->invitations()->where('invited_by', $member->id)->delete();
            }
        });
    }
}
