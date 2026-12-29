<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->withMember($this->user)->create();
});

it('redirects home to the environments of the user\'s team', function (): void {
    Team::factory()->create();

    $this->actingAs($this->user)->get('/')->assertRedirect("/teams/{$this->team->id}/environments");
});

it('lists the environments of the team, without their tokens', function (): void {
    $environment = Environment::factory()->for($this->team)->create();
    Environment::factory()->create();

    $response = $this->actingAs($this->user)->get("/teams/{$this->team->id}/environments")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Environments/Index')
            ->where('team.name', $this->team->name)
            ->where('environments', [[
                'uuid' => $environment->uuid,
                'name' => $environment->name,
                'classification' => $environment->classification,
            ]]));

    expect($response->getContent())->not->toContain($environment->token);
});
