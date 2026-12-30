<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->queued = fn (string $class): string => eventRecord('queued_job', ['class' => $class, 'queue' => 'default']);
    $this->attempt = fn (string $class, string $outcome, int $duration): string => eventRecord('job_attempt', [
        'class' => $class, 'queue' => 'default', 'outcome' => $outcome, 'duration' => $duration,
    ]);
    $this->show = function (string $period): array {
        $props = eventPage($this->user, "/environments/{$this->environment->uuid}/jobs?period={$period}");
        $props['rows'] = array_map(fn (array $row): array => array_diff_key($row, ['id' => 0]), $props['table']['rows']);

        return $props;
    };
});

it('counts queued jobs apart from the attempts to run them', function (string $period): void {
    storeRecords($this->environment, [
        ($this->queued)('App\Jobs\ChargeCustomer'),
        ($this->queued)('App\Jobs\ChargeCustomer'),
        ($this->attempt)('App\Jobs\ChargeCustomer', 'released', 1_000_000),
        ($this->attempt)('App\Jobs\ChargeCustomer', 'processed', 2_000_000),
        ($this->attempt)('App\Jobs\ChargeCustomer', 'failed', 6_000_000),
        // Run at once on the "sync" connection, so it was never queued.
        ($this->attempt)('App\Jobs\ClearCart', 'processed', 1_000_000),
    ]);

    $props = ($this->show)($period);

    expect($props['summary'])->toBe([
        'events' => 6, 'queued' => 2, 'attempts' => 4, 'processed' => 2, 'released' => 1, 'failed' => 1,
        'average' => 2_500_000, 'p95' => 6_000_000, 'previous' => 0,
    ])->and(array_map(array_sum(...), $props['chart']['series']))->toBe(['processed' => 2, 'released' => 1, 'failed' => 1])
        ->and($props['rows'])->toHaveCount(2)
        ->and($props['rows'])->toContain([
            'job' => 'App\Jobs\ChargeCustomer', 'queue' => 'default', 'queued' => 2, 'processed' => 1, 'released' => 1,
            'failed' => 1, 'total' => 3, 'average' => 3_000_000, 'p95' => 6_000_000,
        ])
        ->and($props['rows'])->toContain([
            'job' => 'App\Jobs\ClearCart', 'queue' => 'default', 'queued' => 0, 'processed' => 1, 'released' => 0,
            'failed' => 0, 'total' => 1, 'average' => 1_000_000, 'p95' => 1_000_000,
        ]);
})->with(['1H', '24H']);

it('has figures while no worker runs, but no durations', function (): void {
    storeRecords($this->environment, [($this->queued)('App\Jobs\ChargeCustomer')]);

    $props = ($this->show)('24H');

    expect($props['summary'])->toMatchArray(['events' => 1, 'queued' => 1, 'attempts' => 0])
        ->and($props['rows'][0])->toMatchArray(['queued' => 1, 'total' => 0, 'average' => null, 'p95' => null]);
});
