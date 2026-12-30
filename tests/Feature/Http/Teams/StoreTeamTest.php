<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create();
});

it('shows the form in the shell of the current team', function (): void {
    $team = Team::factory()->withMember($this->user)->create();

    $this->actingAs($this->user)->get('/teams/create')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Teams/Create')
            ->where('team', ['id' => $team->id, 'name' => $team->name]));
});

it('shows the form at home, and by its address, to a user without a team', function (string $url): void {
    $this->actingAs($this->user)->get($url)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Teams/Create')
            ->where('team', null)
            ->where('switcher.teams', []));
})->with(['/', '/teams/create']);

it('creates a team that the user owns, and says so once', function (): void {
    $response = $this->actingAs($this->user)->post('/teams', ['name' => 'Acme Platform']);

    $team = Team::sole();
    $response->assertRedirect("/teams/{$team->id}/members");
    expect($this->user->can('delete', $team))->toBeTrue();

    $this->get("/teams/{$team->id}/members")
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('members', 1)
            ->hasFlash('notice', 'Acme Platform is created. You are its owner.'));
    $this->get("/teams/{$team->id}/members")
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->missingFlash('notice'));
});

it('gives its owner nothing in another team', function (): void {
    $other = Team::factory()->withMember($this->user)->withMember(User::factory()->create(), TeamRole::Owner)->create();
    $environment = Environment::factory()->for($other)->create();

    $this->actingAs($this->user)->post('/teams', ['name' => 'Mine'])->assertSessionHasNoErrors();

    expect($this->user->can('manageMembers', $other))->toBeFalse()
        ->and($this->user->can('delete', $environment))->toBeFalse();
});

it('requires a name that fits', function (string $name): void {
    $this->actingAs($this->user)->post('/teams', ['name' => $name])->assertSessionHasErrors('name');

    expect(Team::count())->toBe(0);
})->with(['', str_repeat('x', 256)]);
