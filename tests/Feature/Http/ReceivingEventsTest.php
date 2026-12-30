<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user, TeamRole::Owner))->create();
    // What a page gives when the browser asks for this one prop after it.
    $this->receiving = function (string $page): mixed {
        $receiving = 'not asked for';

        $this->actingAs($this->user)->get("/environments/{$this->environment->uuid}/{$page}")->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$receiving): void {
                $page->missing('receiving')
                    ->loadDeferredProps('receiving', function (AssertableInertia $page) use (&$receiving): void {
                        $receiving = $page->missing('summary')->toArray()['props']['receiving'];
                    });
            });

        return $receiving;
    };
});

it('says after every page of an environment when events were last stored', function (string $page): void {
    expect(($this->receiving)($page))->toBe(['last_event_at' => null]);

    storeReceipts($this->environment, [[now()->subHours(3), 1], [now()->subHour(), 1]]);
    storeReceipts(Environment::factory()->for($this->environment->team)->create(), [[now(), 1]]);

    expect(($this->receiving)($page))->toBe(['last_event_at' => now()->subHour()->toJSON()]);
})->with(['requests', 'overview', 'settings', 'delete']);

it('is not on other pages', function (): void {
    $page = $this->actingAs($this->user)->get('/')->assertOk()->viewData('page');

    expect($page['deferredProps'])->toBe(['figures' => ['figures']]);
});

it('neither holds up nor breaks a page when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);
    Exceptions::fake();

    $this->actingAs($this->user)->get("/environments/{$this->environment->uuid}/requests")->assertOk();
    Exceptions::assertNothingReported();

    expect(($this->receiving)('requests'))->toBeNull();
    Exceptions::assertReported(ClickHouseException::class);
    Exceptions::assertReportedCount(1);
});

it('refuses a non-member who asks only for this', function (): void {
    $this->actingAs(User::factory()->create())->get("/environments/{$this->environment->uuid}/settings", [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Environments/Settings',
        'X-Inertia-Partial-Data' => 'receiving',
    ])->assertForbidden();
});
