<?php

declare(strict_types=1);

use App\Actions\Teams\CreateTeamAction;
use App\DTOs\Teams\CreateTeamDto;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('creates a team with the user as its only member and owner', function (): void {
    $this->freezeSecond();
    $user = User::factory()->create();

    $team = app(CreateTeamAction::class)($user, new CreateTeamDto('Acme'));

    expect($team->fresh()->name)->toBe('Acme')
        ->and((array) DB::table('team_user')->sole())->toBe([
            'team_id' => $team->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'joined_at' => now()->toDateTimeString(),
        ]);
});
