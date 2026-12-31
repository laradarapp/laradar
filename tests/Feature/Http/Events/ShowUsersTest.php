<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

it('shows signed-in users by name, and their share of all requests', function (): void {
    $this->freezeTime();
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();

    storeRecords($environment, [
        eventRecord('request', ['user' => '1207']),
        eventRecord('request', ['user' => '1207']),
        eventRecord('request', ['user' => '1301']),
        eventRecord('request', ['user' => '']),
        eventRecord('exception', ['user' => '1207']),
        eventRecord('user', ['id' => '1207', 'name' => 'Zoë Müller', 'username' => 'zoe@example.com']),
    ]);

    $props = eventPage($user, "/environments/{$environment->uuid}/users");
    $lastSeen = now()->format('Y-m-d\TH:i:s.u\Z');

    expect($props['summary'])->toBe(['events' => 4, 'users' => 2, 'requests' => 3, 'previous' => 0, 'all_requests' => 4])
        ->and(max($props['chart']['series']['users']))->toBe(2)
        ->and($props['table']['rows'])->toBe([
            ['group' => md5('1207'), 'id' => '1207', 'name' => 'Zoë Müller', 'username' => 'zoe@example.com', 'total' => 2, 'exceptions' => 1, 'last_seen' => $lastSeen],
            // Never described, so the id stands in for the name.
            ['group' => md5('1301'), 'id' => '1301', 'name' => '1301', 'username' => '', 'total' => 1, 'exceptions' => 0, 'last_seen' => $lastSeen],
        ]);

    $found = eventPage($user, "/environments/{$environment->uuid}/users?search=ZOE@");

    expect(array_column($found['table']['rows'], 'id'))->toBe(['1207']);
});
