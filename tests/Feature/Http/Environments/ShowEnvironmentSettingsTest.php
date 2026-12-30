<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

it('shows a member the ingest token', function (): void {
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();

    $this->actingAs($user)
        ->get("/environments/{$environment->uuid}/settings")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Environments/Settings')
            ->where('token', $environment->token)
            ->where('rotation', null)
            ->where('team', ['id' => $environment->team->id, 'name' => $environment->team->name])
            ->where('environment', [
                'uuid' => $environment->uuid,
                'name' => $environment->name,
                'classification' => $environment->classification,
            ]));
});

it('answers 404 for an address that is not an environment', function (string $id): void {
    $this->actingAs(User::factory()->create())->get("/environments/{$id}/settings")->assertNotFound();
})->with(['not-a-uuid', '01a2c14b-f42b-44bb-a4ef-41afc5ded1ca']);
