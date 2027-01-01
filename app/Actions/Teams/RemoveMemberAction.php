<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Removes a member, or lets them leave. Their account stays. The invitations they made stop working, because they may have
 * kept a link.
 */
final readonly class RemoveMemberAction
{
    public function __construct(private RequireAnotherOwnerAction $requireAnotherOwner) {}

    /**
     * @throws ValidationException if the team would be left without an owner
     */
    public function __invoke(Team $team, User $member): void
    {
        DB::transaction(function () use ($team, $member): void {
            $team = Team::query()->lockForUpdate()->findOrFail($team->id);

            ($this->requireAnotherOwner)($team, $member);

            $team->users()->detach($member);
            $team->invitations()->where('invited_by', $member->id)->delete();
        });
    }
}
