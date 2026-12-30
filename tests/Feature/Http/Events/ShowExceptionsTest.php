<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

it('groups exceptions by class and location, under their latest message', function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();
    $record = fn (int $secondsAgo, int $line, string $message, bool $isHandled, string $userId): string => eventRecord('exception', [
        'timestamp' => (int) now()->subSeconds($secondsAgo)->getPreciseTimestamp(6),
        'class' => 'App\Exceptions\OutOfStock', 'file' => 'app/Actions/ReserveStock.php', 'line' => $line,
        'message' => $message, 'handled' => $isHandled, 'user' => $userId,
    ]);

    storeRecords($environment, [
        $record(10, 52, 'Newest', true, '7'),
        $record(30, 52, 'Oldest', false, '7'),
        $record(20, 52, 'Between', true, '8'),
        $record(40, 60, 'Elsewhere', true, ''),
    ]);

    $props = eventPage($user, "/environments/{$environment->uuid}/exceptions");
    $rows = array_map(fn (array $row): array => array_diff_key($row, ['id' => 0]), $props['table']['rows']);

    expect($props['summary'])->toBe([
        'events' => 4, 'groups' => 2, 'unhandled' => 1, 'unhandled_groups' => 1, 'handled' => 3, 'users' => 2, 'previous' => 0,
    ])->and(array_map(array_sum(...), $props['chart']['series']))->toBe(['handled' => 3, 'unhandled' => 1])
        ->and($rows)->toBe([
            [
                'exception' => 'App\Exceptions\OutOfStock', 'message' => 'Newest', 'location' => 'app/Actions/ReserveStock.php:52',
                'is_unhandled' => true, 'total' => 3, 'users' => 2, 'last_seen' => now()->subSeconds(10)->format('Y-m-d\TH:i:s.u\Z'),
            ],
            [
                'exception' => 'App\Exceptions\OutOfStock', 'message' => 'Elsewhere', 'location' => 'app/Actions/ReserveStock.php:60',
                'is_unhandled' => false, 'total' => 1, 'users' => 0, 'last_seen' => now()->subSeconds(40)->format('Y-m-d\TH:i:s.u\Z'),
            ],
        ]);
});
