<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

it('shows each host, and calls that got no response', function (): void {
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();
    $record = fn (string $host, int $status, int $duration): string => eventRecord('outgoing_request', [
        'host' => $host, 'status' => $status, 'duration' => $duration,
    ]);

    storeRecords($environment, [
        $record('api.stripe.com', 200, 1_000),
        $record('api.stripe.com', 0, 5_000),
        $record('api.stripe.com', 503, 3_000),
        $record('hooks.slack.com', 404, 2_000),
    ]);

    $props = eventPage($user, "/environments/{$environment->uuid}/outgoing-requests");

    expect($props['summary'])->toMatchArray([
        'events' => 4, 'success' => 1, 'client_errors' => 1, 'server_errors' => 1, 'average' => 2_750, 'slowest' => 5_000,
    ])->and(array_map(array_sum(...), $props['chart']['series']))->toBe(['success' => 1, 'client_errors' => 1, 'server_errors' => 1])
        ->and($props['table']['total'])->toBe(2)
        ->and($props['table']['rows'][0])->toMatchArray([
            'host' => 'api.stripe.com', 'success' => 1, 'client_errors' => 0, 'server_errors' => 1, 'failed' => 1,
            'total' => 3, 'average' => 3_000, 'p95' => 5_000,
        ])
        ->and($props['table']['rows'][1])->toMatchArray(['host' => 'hooks.slack.com', 'client_errors' => 1, 'failed' => 0, 'total' => 1]);
});
