<?php

declare(strict_types=1);

use App\Actions\Environments\CreateEnvironmentAction;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->withMember($this->user)->create();
});

it('shows the form', function (): void {
    $this->actingAs($this->user)->get("/teams/{$this->team->id}/environments/create")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Environments/Create'));
});

it('creates an environment in the team and shows its settings', function (): void {
    $response = $this->actingAs($this->user)
        ->post("/teams/{$this->team->id}/environments", ['name' => 'Storefront', 'classification' => 'Production']);

    $environment = Environment::sole();

    $response->assertRedirect("/environments/{$environment->uuid}/settings");

    expect($environment->team_id)->toBe($this->team->id)
        ->and($environment->name)->toBe('Storefront')
        ->and($environment->classification)->toBe('Production');
});

it('requires both names', function (): void {
    $this->actingAs($this->user)
        ->post("/teams/{$this->team->id}/environments")
        ->assertSessionHasErrors(['name', 'classification']);

    expect(Environment::count())->toBe(0);
});

it('answers 404 when the team is deleted at the same moment', function (): void {
    // After the route has found the team.
    app()->resolving(CreateEnvironmentAction::class, fn () => $this->team->delete());

    $this->actingAs($this->user)
        ->post("/teams/{$this->team->id}/environments", ['name' => 'Storefront', 'classification' => 'Production'])
        ->assertNotFound();
});
