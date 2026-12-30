<?php

declare(strict_types=1);

use App\Actions\Teams\FindCurrentTeamAction;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->withMember($this->user)->create(['name' => 'Acme']);
});

it('lists the environments of all teams of the user and of no other, without their tokens', function (): void {
    $billing = Team::factory()->withMember($this->user)->create(['name' => 'Billing']);
    $shop = Environment::factory()->for($this->team)->create(['name' => 'Shop']);
    $api = Environment::factory()->for($billing)->create(['name' => 'API']);
    $foreign = Environment::factory()->create();
    $row = fn (Environment $environment, string $team): array => [
        'uuid' => $environment->uuid,
        'name' => $environment->name,
        'classification' => $environment->classification,
        'team' => $team,
    ];

    $response = $this->actingAs($this->user)->get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Environments/Index')
            ->where('environments', [$row($api, 'Billing'), $row($shop, 'Acme')]));

    foreach ([$shop, $api, $foreign] as $environment) {
        expect($response->getContent())->not->toContain($environment->token);
    }

    $billing->users()->detach($this->user);

    $this->get('/')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('environments', [$row($shop, 'Acme')]));
});

it('creates new environments in the team that was opened last', function (): void {
    $newer = Team::factory()->withMember($this->user)->create();

    $this->actingAs($this->user)->get('/')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('team.id', $this->team->id));

    $this->withSession([FindCurrentTeamAction::SESSION_KEY => $newer->id])->get('/')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('team.id', $newer->id));
});

it('replaces the list of a single team', function (): void {
    $this->actingAs($this->user)->get("/teams/{$this->team->id}/environments")->assertRedirect('/');
});
