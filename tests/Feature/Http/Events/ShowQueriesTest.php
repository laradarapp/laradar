<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

it('shows each statement on each connection', function (): void {
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();
    $record = fn (string $sql, string $connection, int $duration): string => eventRecord('query', [
        'sql' => $sql, 'connection' => $connection, 'duration' => $duration,
    ]);

    storeRecords($environment, [
        $record('select * from "orders" where "id" in (?, ?)', 'pgsql', 2_000),
        $record('select * from "orders" where "id" in (?, ?, ?)', 'pgsql', 4_000),
        $record('select * from "orders" where "id" in (?, ?)', 'reports', 9_000),
    ]);

    $props = eventPage($user, "/environments/{$environment->uuid}/queries");

    expect($props['summary'])->toBe([
        'events' => 3, 'total_time' => 15_000, 'average' => 5_000, 'slowest' => 9_000, 'p95' => 9_000, 'p99' => 9_000,
        'groups' => 2, 'previous' => 0,
    ])->and(array_sum($props['chart']['series']['total']))->toBe(3)
        ->and($props['table']['total'])->toBe(2)
        ->and($props['table']['rows'][0])->toMatchArray([
            'connection' => 'pgsql', 'total' => 2, 'total_time' => 6_000, 'average' => 3_000, 'p95' => 4_000,
        ])
        ->and($props['table']['rows'][0]['query'])->toStartWith('select * from "orders" where "id" in (')
        ->and($props['table']['rows'][1])->toMatchArray(['connection' => 'reports', 'total' => 1, 'total_time' => 9_000]);
});
