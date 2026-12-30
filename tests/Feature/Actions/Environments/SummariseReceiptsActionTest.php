<?php

declare(strict_types=1);

use App\Actions\Environments\FindLastEventAction;
use App\Actions\Environments\SummariseReceiptsAction;
use App\Actions\Ingest\ApplyRetentionAction;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;
use App\Services\ClickHouse\TeamEnvironmentsScope;

beforeEach(function (): void {
    // In the present month, because ClickHouse deletes receipts by the real time.
    $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(12, 0));
    $this->user = User::factory()->create();
    $this->team = Team::factory()->withMember($this->user)->create();
    $this->environment = Environment::factory()->for($this->team)->create();
    $this->figures = fn (): array => app(SummariseReceiptsAction::class)(TeamEnvironmentsScope::forUser($this->user));
    $this->lastEvent = fn (Environment $environment): ?string => app(FindLastEventAction::class)(EventScope::forEnvironment($environment));
});

it('counts events by the month and day they were stored', function (): void {
    $thisMonth = now()->toImmutable()->startOfMonth();
    $lastMonth = $thisMonth->subMonth();
    $soFar = $lastMonth->addDays(9)->setTime(12, 0);
    storeReceipts($this->environment, [
        [$lastMonth->subSecond(), 1],
        [$lastMonth, 10],
        [$soFar->subSecond(), 100],
        [$soFar, 1_000],
        [$thisMonth->subSecond(), 10_000],
        [$thisMonth, 100_000],
        [now()->subSecond(), 1_000_000],
        [now()->subSecond(), 2_000_000],
        // Everything in it was set aside.
        [now(), 0],
    ]);

    $figures = ($this->figures)()[$this->environment->uuid];

    expect(array_diff_key($figures, ['days' => 0]))->toBe([
        'this_month' => 3_100_000,
        'last_month' => 11_110,
        'last_month_so_far' => 110,
        'last_event_at' => now()->subSecond()->toJSON(),
    ])->and($figures['days'])->toHaveCount(30)
        ->and(array_filter($figures['days']))->toBe([19 => 10_000, 20 => 100_000, 29 => 3_000_000])
        ->and(($this->lastEvent)($this->environment))->toBe($figures['last_event_at']);
});

it('has zeros and no last event for an environment that sent nothing', function (): void {
    storeReceipts($this->environment, [[now(), 0]]);

    expect(($this->figures)())->toBe([$this->environment->uuid => [
        'this_month' => 0, 'last_month' => 0, 'last_month_so_far' => 0, 'last_event_at' => null, 'days' => array_fill(0, 30, 0),
    ]])->and(($this->lastEvent)($this->environment))->toBeNull();
});

it('keeps environments apart, and leaves out those of other people', function (): void {
    $second = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $foreign = Environment::factory()->create();
    storeReceipts($this->environment, [[now()->subHours(2), 1]]);
    storeReceipts($second, [[now()->subHour(), 2]]);
    storeReceipts($foreign, [[now(), 4]]);

    expect(array_map(fn (array $figures): array => [$figures['this_month'], $figures['last_event_at']], ($this->figures)()))
        ->toEqual([
            $this->environment->uuid => [1, now()->subHours(2)->toJSON()],
            $second->uuid => [2, now()->subHour()->toJSON()],
        ])
        ->and(($this->lastEvent)($this->environment))->toBe(now()->subHours(2)->toJSON());
});

it('still knows last month when events are kept for one day', function (): void {
    storeReceipts($this->environment, [[now()->startOfMonth()->subSecond(), 7]]);
    // Every change of the retention writes a new part for each one that other tests left.
    $this->emptyTables(...array_keys(ApplyRetentionAction::TABLES));

    try {
        config(['laradar.retention_days' => 1]);
        app(ApplyRetentionAction::class)();

        // Whatever has expired is gone at the latest after this.
        app(ClickHouse::class)->statement('OPTIMIZE TABLE ingest_receipts FINAL');
        expect(($this->figures)()[$this->environment->uuid]['last_month'])->toBe(7);
    } finally {
        config(['laradar.retention_days' => 30]);
        app(ApplyRetentionAction::class)();
    }
});
