<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

it('counts and measures sent notifications by class and channel', function (string $period): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();
    $record = fn (string $channel, int $duration): string => eventRecord('notification', [
        'class' => 'App\Notifications\OrderShipped', 'channel' => $channel, 'duration' => $duration,
    ]);

    storeRecords($environment, [$record('mail', 1_000), $record('mail', 5_000), $record('slack', 3_000)]);

    $props = eventPage($user, "/environments/{$environment->uuid}/notifications?period={$period}");
    $sent = ['notification' => 'App\Notifications\OrderShipped'];
    $last = ['last_sent' => now()->format('Y-m-d\TH:i:s.u\Z')];

    expect($props['summary'])->toBe([
        'events' => 3, 'groups' => 2, 'average' => 3_000, 'slowest' => 5_000, 'p95' => 5_000, 'p99' => 5_000, 'previous' => 0,
    ])->and(array_map(array_sum(...), $props['chart']['series']))->toBe(['sent' => 3])
        ->and(array_map(fn (array $row): array => array_diff_key($row, ['id' => 0]), $props['table']['rows']))->toBe([
            [...$sent, 'channel' => 'mail', 'sent' => 2, 'average' => 3_000, 'p95' => 5_000, ...$last],
            [...$sent, 'channel' => 'slack', 'sent' => 1, 'average' => 3_000, 'p95' => 3_000, ...$last],
        ]);
})->with(['1H', '24H']);
