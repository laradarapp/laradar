<?php

declare(strict_types=1);

use App\Actions\Teams\AcceptInvitationAction;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('refuses a user with another address, and keeps the invitation', function (): void {
    $invitation = TeamInvitation::factory()->create(['email' => 'sam@acme.example']);

    expect(app(AcceptInvitationAction::class)($invitation->id, User::factory()->create()))->toBeNull()
        ->and($invitation->fresh())->not->toBeNull()
        ->and(DB::table('team_user')->count())->toBe(0);
});

it('leaves somebody who is in the team already the role they have', function (): void {
    $owner = User::factory()->create();
    $team = Team::factory()->withMember($owner, TeamRole::Owner)->create();
    $invitation = TeamInvitation::factory()->for($team)->create(['email' => $owner->email, 'role' => TeamRole::Member]);

    expect(app(AcceptInvitationAction::class)($invitation->id, $owner)?->is($team))->toBeTrue()
        ->and(DB::table('team_user')->pluck('role')->all())->toBe(['owner'])
        ->and($invitation->fresh())->toBeNull();
});
