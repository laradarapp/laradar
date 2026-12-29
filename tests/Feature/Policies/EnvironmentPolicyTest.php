<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

it('allows any member of its team', function (TeamRole $role): void {
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user, $role))->create();

    expect($user->can('view', $environment))->toBeTrue();
})->with(TeamRole::cases());

it('refuses a member of another team', function (): void {
    $user = User::factory()->create();
    Team::factory()->withMember($user, TeamRole::Owner)->create();

    expect($user->can('view', Environment::factory()->create()))->toBeFalse();
});
