<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;

it('allows any member of the team', function (TeamRole $role): void {
    $user = User::factory()->create();
    $team = Team::factory()->withMember($user, $role)->create();

    expect($user->can('view', $team))->toBeTrue()
        ->and($user->can('createEnvironment', $team))->toBeTrue();
})->with(TeamRole::cases());

it('refuses a member of another team', function (): void {
    $user = User::factory()->create();
    Team::factory()->withMember($user, TeamRole::Owner)->create();
    $team = Team::factory()->create();

    expect($user->can('view', $team))->toBeFalse()
        ->and($user->can('createEnvironment', $team))->toBeFalse();
});
