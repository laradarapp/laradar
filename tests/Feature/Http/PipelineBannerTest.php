<?php

declare(strict_types=1);

use App\Actions\Ingest\FindMissingTablesAction;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\Spool;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->freezeSecond();

    $user = User::factory()->create();
    $team = Team::factory()->withMember($user)->create();
    Environment::factory()->for($team)->create();

    $this->expectPipeline = fn (?array $expected) => $this->actingAs($user)->get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('pipeline', $expected));

    // What the page has at first, and then the answer to the request that follows it.
    $this->expectMissing = fn (array $pipeline, ?array $missing) => ($this->expectPipeline)($pipeline)
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->loadDeferredProps(
            'pipeline',
            fn (AssertableInertia $page): AssertableInertia => $page->where('pipeline', [...$pipeline, 'missing' => $missing]),
        ));

    $this->loseClickHouse = function (): void {
        config(['laradar.clickhouse.port' => 1]);
        app()->forgetInstance(ClickHouse::class);
        Exceptions::fake();
    };

    $this->waitFor = function (int $seconds): string {
        $file = $this->spoolPath('incoming/'.implode('_', $this->acceptBatch(recentBatch())).'.gz');
        touch($file, (int) now()->timestamp - $seconds);

        return $file;
    };
});

it('warns once the oldest batch has waited for more than five minutes', function (): void {
    ($this->expectPipeline)(null);

    $file = ($this->waitFor)(300);
    ($this->expectPipeline)(['behind' => null, 'quarantined' => 0, 'isFull' => false]);

    $this->travel(1)->second();
    ($this->expectPipeline)(['behind' => '5 minutes', 'quarantined' => 0, 'isFull' => false]);

    unlink($file);
    ($this->expectPipeline)(null);
});

it('warns about a quarantined drain batch until it is gone', function (): void {
    $directory = $this->spoolPath('quarantine/'.Str::uuid7());
    File::ensureDirectoryExists($directory);
    ($this->expectPipeline)(['behind' => null, 'quarantined' => 1, 'isFull' => false]);

    rmdir($directory);
    ($this->expectPipeline)(null);
});

it('warns about records that were set aside until they are gone', function (): void {
    $batch = $this->setAsideRecords([[1, 'x']]);
    ($this->expectPipeline)(['behind' => null, 'quarantined' => 1, 'isFull' => false]);

    unlink($this->spoolPath('quarantine/records/'.implode('_', $batch).'.set-aside'));
    ($this->expectPipeline)(null);
});

it('gives both warnings together', function (): void {
    ($this->waitFor)(750);
    $this->setAsideRecords([[1, 'x']]);
    $this->setAsideRecords([[1, 'x']]);

    ($this->expectPipeline)(['behind' => '12 minutes', 'quarantined' => 2, 'isFull' => false]);
});

it('says that the disk of the spool is almost full once a batch has waited for more than 30 seconds', function (): void {
    ($this->waitFor)(30);
    $this->freeBytes = Spool::RESERVE_BYTES - 1;
    ($this->expectPipeline)(null);

    $this->travel(1)->second();
    ($this->expectPipeline)(['behind' => null, 'quarantined' => 0, 'isFull' => true]);
});

it('says what ClickHouse lacks once a batch has waited for more than 30 seconds', function (string $missing): void {
    $clickHouse = $this->incompleteClickHouse($missing);
    app()->when(FindMissingTablesAction::class)->needs(ClickHouse::class)->give(fn (): ClickHouse => $clickHouse);
    ($this->waitFor)(31);

    ($this->expectMissing)(['behind' => null, 'quarantined' => 0, 'isFull' => false], [$missing]);
    expect(clickHouseTimeout($clickHouse))->toBe(3);
})->with('what ClickHouse may lack');

it('asks as well when something is in quarantine and nothing waits', function (): void {
    $clickHouse = $this->incompleteClickHouse('query_events');
    app()->when(FindMissingTablesAction::class)->needs(ClickHouse::class)->give(fn (): ClickHouse => $clickHouse);
    $this->setAsideRecords([[1, 'x']]);

    ($this->expectMissing)(['behind' => null, 'quarantined' => 1, 'isFull' => false], ['query_events']);
});

it('finds nothing missing in a migrated ClickHouse', function (): void {
    ($this->waitFor)(31);

    ($this->expectMissing)(['behind' => null, 'quarantined' => 0, 'isFull' => false], []);
});

it('does not ask ClickHouse while nothing waits for long or is in quarantine', function (?int $seconds): void {
    ($this->loseClickHouse)();

    if ($seconds !== null) {
        ($this->waitFor)($seconds);
    }

    $response = ($this->expectPipeline)(null);

    expect($response->inertiaPage()['deferredProps'] ?? [])->not->toHaveKey('pipeline');
    Exceptions::assertNothingReported();
})->with(['nothing waits' => [null], 'a batch on its way' => [30]]);

it('opens the page and keeps the warning when ClickHouse is down', function (): void {
    ($this->loseClickHouse)();
    ($this->waitFor)(750);

    ($this->expectPipeline)(['behind' => '12 minutes', 'quarantined' => 0, 'isFull' => false]);
    Exceptions::assertNothingReported();

    ($this->expectMissing)(['behind' => '12 minutes', 'quarantined' => 0, 'isFull' => false], null);
});

it('tells a guest nothing', function (): void {
    ($this->waitFor)(750);

    $this->get('/login')->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('pipeline', null));
});

it('still opens the page when the spool cannot be read', function (): void {
    Exceptions::fake();
    File::ensureDirectoryExists($this->spoolPath());
    chmod($this->spoolPath(), 0);

    try {
        ($this->expectPipeline)(null);
    } finally {
        chmod($this->spoolPath(), 0770);
    }

    Exceptions::assertReported(RuntimeException::class);
});

describe('alerts that nobody checks', function (): void {
    beforeEach(function (): void {
        $this->expectUnchecked = fn (?string $expected) => $this->get('/')->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('unchecked', $expected)->where('pipeline', null));
        $this->user = User::query()->sole();
        $this->actingAs($this->user);
        $this->checkedAt = fn (?int $secondsAgo, int $installedAgo = 86_400) => DB::table('alert_notifier')->update([
            'completed_at' => $secondsAgo === null ? null : now()->subSeconds($secondsAgo), 'created_at' => now()->subSeconds($installedAgo),
        ]);
    });

    it('warns somebody who relies on them', function (Closure $rely, ?int $secondsAgo, int $installedAgo, ?string $expected): void {
        ($this->checkedAt)($secondsAgo, $installedAgo);
        ($this->expectUnchecked)(null);

        $rely($this->user);
        ($this->loseClickHouse)();
        $response = ($this->expectUnchecked)($expected);

        expect($response->inertiaPage()['deferredProps'] ?? [])->not->toHaveKey('pipeline');
        Exceptions::assertNothingReported();
    })->with([
        'a subscription' => [fn (User $user) => subscribe($user, Environment::query()->sole())],
        'the address of the operator' => [fn () => config(['laradar.operator_email' => 'ops@example.com'])],
    ])->with([
        'fresh' => [600, 86_400, null],
        'old' => [1_500, 86_400, '25 minutes ago'],
        'never' => [null, 601, 'never'],
        'just installed' => [null, 600, null],
    ]);

    it('still opens the page when its tables are missing', function (): void {
        Exceptions::fake();
        Schema::drop('alert_notifier');

        ($this->expectUnchecked)(null);
        Exceptions::assertReported(QueryException::class);
    });
});
