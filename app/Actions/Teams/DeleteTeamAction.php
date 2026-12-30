<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Actions\Environments\DeleteEventsAction;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

final readonly class DeleteTeamAction
{
    public function __construct(private DeleteEventsAction $deleteEvents) {}

    /**
     * Deletes the team with its environments, memberships and invitations. Accounts stay.
     */
    public function __invoke(Team $team): void
    {
        $uuids = DB::transaction(function () use ($team): array {
            // An environment that is being created waits for this, and then fails, instead of being left behind.
            $team = Team::query()->lockForUpdate()->findOrFail($team->id);

            $uuids = $team->environments()->pluck('uuid')->all();
            $team->environments()->delete();
            $team->delete();

            return $uuids;
        });

        // PostgreSQL first. That puts the events out of reach and refuses the tokens, whatever ClickHouse does.
        ($this->deleteEvents)($uuids);
    }
}
