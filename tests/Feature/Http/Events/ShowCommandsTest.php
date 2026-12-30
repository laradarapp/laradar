<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

it('counts the runs of each command by how they ended', function (string $period): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();
    $record = fn (string $name, string $outcome, int $duration): string => eventRecord('command', [
        'name' => $name, 'outcome' => $outcome, 'duration' => $duration,
    ]);

    storeRecords($environment, [
        $record('orders:export', 'successful', 1_000_000),
        $record('orders:export', 'successful', 2_000_000),
        $record('orders:export', 'failed', 6_000_000),
        $record('cache:prune', 'successful', 1_000_000),
    ]);

    $props = eventPage($user, "/environments/{$environment->uuid}/commands?period={$period}");

    expect($props['summary'])->toBe([
        'events' => 4, 'successful' => 3, 'failed' => 1, 'average' => 2_500_000, 'slowest' => 6_000_000, 'p95' => 6_000_000,
        'p99' => 6_000_000, 'previous' => 0,
    ])->and(array_map(array_sum(...), $props['chart']['series']))->toBe(['successful' => 3, 'failed' => 1])
        ->and(array_map(fn (array $row): array => array_diff_key($row, ['id' => 0]), $props['table']['rows']))->toBe([
            ['command' => 'orders:export', 'successful' => 2, 'failed' => 1, 'total' => 3, 'average' => 3_000_000, 'p95' => 6_000_000],
            ['command' => 'cache:prune', 'successful' => 1, 'failed' => 0, 'total' => 1, 'average' => 1_000_000, 'p95' => 1_000_000],
        ]);
})->with(['1H', '24H']);
