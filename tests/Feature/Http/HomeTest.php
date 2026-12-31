<?php

declare(strict_types=1);

use App\Actions\Teams\FindCurrentTeamAction;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->withMember($this->user)->create(['name' => 'Acme']);
    // Opens the page as the browser does, and gives the figures that it asks for afterwards.
    $this->figures = function (): ?array {
        $figures = null;

        $this->actingAs($this->user)->get('/')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$figures): void {
            $page->has('environments')->missing('figures')
                ->loadDeferredProps('figures', function (AssertableInertia $page) use (&$figures): void {
                    $figures = $page->toArray()['props']['figures'];
                });
        });

        return $figures;
    };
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

it('shares only the name and email address of the user', function (): void {
    $this->actingAs($this->user)->get('/')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('user', ['name' => $this->user->name, 'email' => $this->user->email]));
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

it('shows afterwards what the environments of all teams have sent', function (): void {
    // In the present month, because ClickHouse deletes receipts by the real time.
    $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(12, 0));
    $shop = Environment::factory()->for($this->team)->create();
    $api = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $foreign = Environment::factory()->for(Team::factory()->withMember(User::factory()->create()))->create();
    $lastMonth = now()->subMonth()->toImmutable();
    storeReceipts($shop, [[$lastMonth->subHour(), 3], [$lastMonth->addHour(), 4], [now()->subHour(), 5], [now(), 6]]);
    storeReceipts($api, [[$lastMonth, 7]]);
    storeReceipts($foreign, [[now(), 8]]);

    $figures = ($this->figures)();

    expect($figures)->toHaveCount(2)
        ->and(array_diff_key($figures[$shop->uuid], ['days' => 0]))->toBe([
            'this_month' => 11, 'last_month' => 7, 'last_month_so_far' => 3, 'last_event_at' => now()->toJSON(),
        ])
        ->and($figures[$shop->uuid]['days'][29])->toBe(11)
        ->and(array_diff_key($figures[$api->uuid], ['days' => 0]))->toBe([
            'this_month' => 0, 'last_month' => 7, 'last_month_so_far' => 0, 'last_event_at' => $lastMonth->toJSON(),
        ]);
});

it('says how long events are kept', function (): void {
    config(['laradar.retention_days' => '14']);

    $this->actingAs($this->user)->get('/')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('retention_days', 14));
});

it('opens without figures, and with every name, when ClickHouse is unreachable', function (): void {
    Environment::factory()->for($this->team)->create(['name' => 'Shop']);
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);
    Exceptions::fake();

    expect(($this->figures)())->toBeNull();
    $this->get('/')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('environments.0.name', 'Shop'));

    Exceptions::assertReported(ClickHouseException::class);
    Exceptions::assertReportedCount(1);
});
