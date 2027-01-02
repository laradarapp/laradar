<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->owner = User::factory()->create(['password' => 'a-long-password']);
    $this->member = User::factory()->create(['password' => 'a-long-password']);
    $this->team = Team::factory()->withMember($this->owner, TeamRole::Owner)->withMember($this->member)->create();
    $this->environment = Environment::factory()->for($this->team)->create(['name' => 'Storefront', 'classification' => 'Production']);
    $this->url = "/environments/{$this->environment->uuid}";
    $this->notice = 'Storefront, Production is deleted. Removing its events from storage can take up to 90 days.';
    $this->useClickHousePort = function (int $port): void {
        config(['laradar.clickhouse.port' => $port]);
        app()->forgetInstance(ClickHouse::class);
    };
    // One line for each deletion that could not reach ClickHouse, and so proof that it was asked.
    $this->logged = [];
    Log::listen(function ($message): void {
        $this->logged[] = $message->message;
    });
});

it('offers the deletion to owners only', function (): void {
    foreach ([[$this->owner, true], [$this->member, false]] as [$user, $mayDelete]) {
        $this->flushSession()->actingAs($user)->get("{$this->url}/settings")
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('can_delete', $mayDelete));
    }

    $this->get("{$this->url}/delete")->assertForbidden();
    $this->flushSession()->actingAs($this->owner)->get("{$this->url}/delete")->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Environments/Delete')
            ->where('environment.name', 'Storefront')
            ->where('team.id', $this->team->id));
});

it('refuses a member, even with their password', function (): void {
    ($this->useClickHousePort)(1);

    $this->actingAs($this->member)->delete($this->url, ['password' => 'a-long-password'])->assertForbidden();

    expect($this->environment->fresh())->not->toBeNull()->and($this->logged)->toBe([]);
});

it('deletes nothing without the right password, and nothing at the sixth try in a minute', function (): void {
    ($this->useClickHousePort)(1);
    $this->actingAs($this->owner);

    $this->delete($this->url)->assertSessionHasErrors('password');

    foreach (range(1, 5) as $try) {
        $this->delete($this->url, ['password' => 'wrong'])->assertSessionHasErrors(['password' => 'That is not your password.']);
    }

    $this->freezeTime();
    $this->delete($this->url, ['password' => 'a-long-password'])->assertSessionHasErrors('password');

    expect(session('errors')->first('password'))->toStartWith('Too many attempts.')
        ->and($this->environment->fresh())->not->toBeNull()
        ->and($this->logged)->toBe([]);

    // Another owner is not held up.
    $this->team->users()->updateExistingPivot($this->member, ['role' => 'owner']);
    $this->flushSession()->actingAs($this->member)->delete($this->url, ['password' => 'wrong'])
        ->assertSessionHasErrors(['password' => 'That is not your password.']);

    $this->travel(61)->seconds();
    $this->flushSession()->actingAs($this->owner)->delete($this->url, ['password' => 'a-long-password'])->assertRedirect('/');

    expect($this->environment->fresh())->toBeNull();
});

it('forgets wrong tries after the right password', function (): void {
    ($this->useClickHousePort)(1);
    $other = Environment::factory()->for($this->team)->create();
    $this->actingAs($this->owner);

    foreach (range(1, 4) as $try) {
        $this->delete($this->url, ['password' => 'wrong']);
    }

    $this->delete($this->url, ['password' => 'a-long-password'])->assertSessionHasNoErrors();
    $this->delete("/environments/{$other->uuid}", ['password' => 'wrong'])
        ->assertSessionHasErrors(['password' => 'That is not your password.']);
    $this->delete("/environments/{$other->uuid}", ['password' => 'a-long-password'])->assertSessionHasNoErrors();
});

it('puts an environment out of reach at once, whatever ClickHouse does', function (?Closure $port): void {
    storeRecords($this->environment, [requestRecord()]);
    $other = Environment::factory()->for($this->team)->create();
    storeAlerts($this->environment, $this->member);
    storeAlerts($other, $this->member);
    $token = $this->environment->token;
    $figures = fn (): int => $this->storedFigures([$this->environment->uuid])['rows'];
    expect($figures())->toBe(1);

    $real = config('laradar.clickhouse.port');
    if ($port !== null) {
        ($this->useClickHousePort)($port());
    }

    $startedAt = microtime(true);
    $this->actingAs($this->owner)->delete($this->url, ['password' => 'a-long-password'])
        ->assertRedirect('/')
        ->assertInertiaFlash('notice', $this->notice);

    expect(microtime(true) - $startedAt)->toBeLessThan(10)
        ->and(array_unique(alertRows()))->toBe(['alert_settings' => 1]);

    ($this->useClickHousePort)($real);

    $pages = array_filter(
        Route::getRoutes()->getRoutes(),
        fn ($route): bool => str_starts_with($route->uri(), 'environments/{environment}') && in_array('GET', $route->methods(), true),
    );
    expect(count($pages))->toBeGreaterThan(14);

    foreach ($pages as $route) {
        $this->get(str_replace('{environment}', $this->environment->uuid, $route->uri()))->assertNotFound();
    }

    $this->get('/')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('environments', 1)
        ->where('environments.0.uuid', $other->uuid));
    $this->withToken($token)->get('/api/v1/ingest')->assertUnauthorized();
    $this->withToken($other->token)->get('/api/v1/ingest')->assertNoContent();

    if ($port === null) {
        $giveUpAt = microtime(true) + 60;

        while ($figures() !== 0 && microtime(true) < $giveUpAt) {
            usleep(200_000);
        }

        expect($figures())->toBe(0);
    } else {
        expect($figures())->toBe(1)->and($this->logged)->toHaveCount(1);
    }
})->with([
    'running' => [null],
    'refusing' => [fn (): int => 1],
    'silent' => [fn (): int => silentPort()],
]);

it('asks nothing of ClickHouse when PostgreSQL fails', function (): void {
    ($this->useClickHousePort)(1);
    Exceptions::fake();
    Environment::deleting(fn () => throw new RuntimeException('The connection is lost.'));

    $this->actingAs($this->owner)->delete($this->url, ['password' => 'a-long-password'])->assertInternalServerError();

    expect($this->environment->fresh())->not->toBeNull()->and($this->logged)->toBe([]);
});

it('leaves a waiting batch of the environment to the drainer, which goes on to the next', function (): void {
    $other = Environment::factory()->for($this->team)->create();
    [$deleted] = $this->acceptBatch(gzencode(requestRecord()), $this->environment->uuid, (string) Str::uuid7(now()->subMinute()));
    $this->acceptBatch(gzencode(requestRecord()), $other->uuid);

    $this->actingAs($this->owner)->delete($this->url, ['password' => 'a-long-password'])->assertRedirect('/');
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->spoolFiles('incoming'))->toBe([])
        ->and($this->spoolFiles('sealed'))->toBe([])
        ->and($this->spoolFiles('quarantine'))->toBe([])
        ->and($this->storedFigures([$deleted])['rows'])->toBe(1)
        ->and($this->storedFigures([$other->uuid])['rows'])->toBe(1);

    $this->get("{$this->url}/requests")->assertNotFound();
});
