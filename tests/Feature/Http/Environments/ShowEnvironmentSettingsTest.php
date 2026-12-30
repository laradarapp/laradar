<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use Inertia\Testing\AssertableInertia;

it('shows a member the ingest token', function (): void {
    config(['app.url' => 'https://laradar.example/']);
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();

    $this->actingAs($user)
        ->get("/environments/{$environment->uuid}/settings")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Environments/Settings')
            ->where('token', $environment->token)
            ->where('rotation', null)
            ->where('server_url', 'https://laradar.example')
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

it('stays useful when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user, TeamRole::Owner))->create();
    $url = "/environments/{$environment->uuid}";

    $this->actingAs($user)->get("{$url}/settings")->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('token', $environment->token)
        ->where('can_delete', true)
        ->loadDeferredProps('receiving', fn (AssertableInertia $page): AssertableInertia => $page->where('receiving', null)));

    $this->put($url, ['name' => 'Renamed', 'classification' => 'Testing'])->assertSessionHasNoErrors();
    $this->post("{$url}/token")->assertSessionHasNoErrors();

    expect($environment->fresh()->name)->toBe('Renamed')
        ->and($environment->fresh()->token)->not->toBe($environment->token);
});
