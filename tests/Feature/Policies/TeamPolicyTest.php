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

it('lets only an owner manage members and delete the team', function (TeamRole $role, bool $isAllowed): void {
    $user = User::factory()->create();
    $team = Team::factory()->withMember($user, $role)->withMember(User::factory()->create(), TeamRole::Owner)->create();

    expect($user->can('manageMembers', $team))->toBe($isAllowed)
        ->and($user->can('delete', $team))->toBe($isAllowed);
})->with([[TeamRole::Owner, true], [TeamRole::Member, false]]);

it('refuses an owner of another team', function (): void {
    $user = User::factory()->create();
    Team::factory()->withMember($user, TeamRole::Owner)->create();
    $team = Team::factory()->create();

    expect($user->can('view', $team))->toBeFalse()
        ->and($user->can('createEnvironment', $team))->toBeFalse()
        ->and($user->can('manageMembers', $team))->toBeFalse()
        ->and($user->can('delete', $team))->toBeFalse();
});
