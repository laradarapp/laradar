<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->withMember($this->user)->create();
    $this->environment = Environment::factory()->for($this->team)->create(['name' => 'Shop', 'classification' => 'Staging']);
    $this->url = "/environments/{$this->environment->uuid}";
    $this->row = fn (): array => (array) DB::table('environments')->find($this->environment->id);
});

it('lets a member change the names, and nothing else', function (): void {
    $other = Team::factory()->withMember($this->user)->create();
    $before = ($this->row)();

    $this->actingAs($this->user)
        ->put($this->url, [
            'name' => 'Storefront',
            'classification' => 'Production',
            'team_id' => $other->id,
            'uuid' => '01a2c14b-f42b-44bb-a4ef-41afc5ded1ca',
            'token' => 'ldr_chosen',
            'token_hash' => hash('sha256', 'ldr_chosen'),
        ])
        ->assertRedirect("{$this->url}/settings")
        ->assertInertiaFlash('notice', 'The names are saved.');

    $changed = ['name' => 'Storefront', 'classification' => 'Production'];

    expect(Arr::except(($this->row)(), 'updated_at'))->toBe(Arr::except([...$before, ...$changed], 'updated_at'));
});

it('requires both names', function (array $names, string $field): void {
    $before = ($this->row)();

    $this->actingAs($this->user)->put($this->url, $names)->assertSessionHasErrors($field);

    expect(($this->row)())->toBe($before);
})->with([
    [['name' => '', 'classification' => 'Production'], 'name'],
    [['name' => 'Shop'], 'classification'],
    [['name' => str_repeat('x', 256), 'classification' => 'Production'], 'name'],
]);
