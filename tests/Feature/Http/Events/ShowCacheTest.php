<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->store = fn (array $events) => storeRecords($this->environment, array_map(
        fn (array $event): string => eventRecord('cache_event', ['key' => $event[0], 'event' => $event[1]]),
        $events,
    ));
    $this->show = fn (string $query = ''): array => eventPage($this->user, "/environments/{$this->environment->uuid}/cache{$query}");
});

it('counts every outcome of each key', function (): void {
    ($this->store)([
        ['settings', 'hit'], ['settings', 'hit'], ['settings', 'miss'], ['settings', 'write'],
        ['settings', 'delete'], ['settings', 'write_failed'], ['settings', 'delete_failed'],
        ['cart:1', 'miss'],
    ]);

    $props = ($this->show)();

    expect($props['summary'])->toBe([
        'events' => 8, 'reads' => 4, 'hits' => 2, 'misses' => 2, 'writes' => 1, 'deletes' => 1, 'groups' => 2, 'previous' => 0,
    ])->and(array_map(array_sum(...), $props['chart']['series']))->toBe(['hits' => 2, 'misses' => 2])
        ->and($props['table']['rows'][0])->toMatchArray([
            'key' => 'settings', 'hits' => 2, 'misses' => 1, 'writes' => 1, 'deletes' => 1, 'failures' => 2,
        ])
        ->and(round($props['table']['rows'][0]['hit_rate'], 4))->toBe(0.6667)
        ->and($props['table']['rows'][1])->toMatchArray(['key' => 'cart:1', 'hits' => 0, 'misses' => 1, 'hit_rate' => 0]);
});

it('has figures when nothing was read', function (): void {
    ($this->store)([['settings', 'write_failed']]);

    $props = ($this->show)();

    // The page is empty only without events, not when its headline is zero.
    expect($props['summary'])->toMatchArray(['events' => 1, 'reads' => 0])
        ->and($props['table']['rows'][0])->toMatchArray(['key' => 'settings', 'hit_rate' => null, 'failures' => 1]);
});

it('puts keys that were never read last, in both directions', function (): void {
    ($this->store)([['always', 'hit'], ['never', 'miss'], ['unread', 'write']]);

    foreach (['desc' => ['always', 'never', 'unread'], 'asc' => ['never', 'always', 'unread']] as $direction => $keys) {
        expect(array_column(($this->show)("?sort=hit_rate&direction={$direction}")['table']['rows'], 'key'))->toBe($keys);
    }
});
