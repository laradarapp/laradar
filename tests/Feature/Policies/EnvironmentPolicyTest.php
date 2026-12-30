<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

it('allows any member of its team', function (TeamRole $role): void {
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user, $role))->create();

    expect($user->can('view', $environment))->toBeTrue()
        ->and($user->can('update', $environment))->toBeTrue();
})->with(TeamRole::cases());

it('lets only an owner of its team delete it', function (TeamRole $role, bool $isAllowed): void {
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user, $role))->create();

    expect($user->can('delete', $environment))->toBe($isAllowed);
})->with([[TeamRole::Owner, true], [TeamRole::Member, false]]);

it('refuses an owner of another team', function (): void {
    $user = User::factory()->create();
    Team::factory()->withMember($user, TeamRole::Owner)->create();

    $environment = Environment::factory()->create();

    expect($user->can('view', $environment))->toBeFalse()
        ->and($user->can('update', $environment))->toBeFalse()
        ->and($user->can('delete', $environment))->toBeFalse();
});
