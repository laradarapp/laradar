<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

it('counts and measures sent mail by mailable', function (string $period): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();
    $record = fn (int $minutesAgo, string $class, int $duration): string => eventRecord('mail', [
        'timestamp' => (int) now()->subMinutes($minutesAgo)->getPreciseTimestamp(6), 'class' => $class, 'duration' => $duration,
    ]);

    storeRecords($environment, [
        $record(3, 'App\Mail\Receipt', 1_000),
        $record(2, 'App\Mail\Receipt', 5_000),
        // Sent without a mailable, such as with Mail::raw().
        $record(1, '', 3_000),
    ]);

    $props = eventPage($user, "/environments/{$environment->uuid}/mail?period={$period}");
    $time = fn (int $minutesAgo): string => now()->subMinutes($minutesAgo)->format('Y-m-d\TH:i:s.u\Z');

    expect($props['summary'])->toBe([
        'events' => 3, 'groups' => 2, 'average' => 3_000, 'slowest' => 5_000, 'p95' => 5_000, 'p99' => 5_000, 'previous' => 0,
    ])->and(array_map(array_sum(...), $props['chart']['series']))->toBe(['sent' => 3])
        ->and(array_map(fn (array $row): array => array_diff_key($row, ['id' => 0]), $props['table']['rows']))->toBe([
            ['mailable' => 'App\Mail\Receipt', 'sent' => 2, 'average' => 3_000, 'p95' => 5_000, 'last_sent' => $time(2)],
            ['mailable' => '', 'sent' => 1, 'average' => 3_000, 'p95' => 3_000, 'last_sent' => $time(1)],
        ]);
})->with(['1H', '24H']);
