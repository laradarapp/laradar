<?php

declare(strict_types=1);

use App\Actions\Teams\FindCurrentTeamAction;
use App\Enums\TeamRole;
use App\Models\Environment;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->freezeSecond();

    $this->user = User::factory()->create(['name' => 'Maya']);
    $this->team = Team::factory()->withMember($this->user)->create(['name' => 'Acme']);
    $this->props = function (string $url): array {
        $props = [];
        $this->actingAs($this->user)->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

        return $props;
    };
});

it('shows the members of the team', function (): void {
    $jonas = User::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create();
    $this->team->users()->attach($jonas, ['role' => TeamRole::Owner->value]);
    TeamInvitation::factory()->for($this->team)->create(['email' => 'sam@acme.example']);
    Team::factory()->withMember(User::factory()->create())->create();

    $this->actingAs($this->user)->get("/teams/{$this->team->id}/members")
        ->assertOk()
        ->assertDontSee('sam@acme.example')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Teams/Members')
            ->where('team', ['id' => $this->team->id, 'name' => 'Acme'])
            ->where('members', [
                [
                    'id' => $jonas->id,
                    'name' => $jonas->name,
                    'email' => $jonas->email,
                    'role' => 'owner',
                    'has_two_factor' => true,
                    'joined_at' => null,
                    'is_you' => false,
                ],
                [
                    'id' => $this->user->id,
                    'name' => 'Maya',
                    'email' => $this->user->email,
                    'role' => 'member',
                    'has_two_factor' => false,
                    'joined_at' => now()->toJSON(),
                    'is_you' => true,
                ],
            ]));
});

it('says that two-factor login is off while it is only being set up', function (): void {
    $this->user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    expect(($this->props)("/teams/{$this->team->id}/members")['members'][0]['has_two_factor'])->toBeFalse();
});

it('remembers the team', function (): void {
    $newer = Team::factory()->withMember($this->user)->create();

    $this->actingAs($this->user)->get("/teams/{$newer->id}/members")
        ->assertSessionHas(FindCurrentTeamAction::SESSION_KEY, $newer->id);
});

it('offers only the teams of the user, and on an environment page those of its team', function (): void {
    $second = Team::factory()->withMember($this->user)->create(['name' => 'Billing']);
    $foreign = Team::factory()->create(['name' => 'Foreign']);
    $shop = Environment::factory()->for($this->team)->create(['name' => 'Shop']);
    $admin = Environment::factory()->for($this->team)->create(['name' => 'Admin']);
    Environment::factory()->for($second)->create();
    Environment::factory()->for($foreign)->create();
    $namesOf = fn (?array $items): ?array => $items === null ? null : array_column($items, 'name');

    $switcher = ($this->props)("/teams/{$this->team->id}/members")['switcher'];
    expect($namesOf($switcher['teams']))->toBe(['Acme', 'Billing'])
        ->and($switcher['environments'])->toBeNull();

    $switcher = ($this->props)("/environments/{$shop->uuid}/settings")['switcher'];
    expect($namesOf($switcher['teams']))->toBe(['Acme', 'Billing'])
        ->and($namesOf($switcher['environments']))->toBe(['Admin', 'Shop'])
        ->and(json_encode($switcher))->not->toContain($admin->token);

    $second->users()->detach($this->user);

    expect($namesOf(($this->props)("/environments/{$shop->uuid}/settings")['switcher']['teams']))->toBe(['Acme']);
});
