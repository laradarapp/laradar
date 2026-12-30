<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

it('counts every run of a task, and measures those with a duration', function (string $period): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();
    $record = function (int $minutesAgo, string $schedule, string $outcome, ?int $duration): string {
        $changes = [
            'timestamp' => (int) now()->subMinutes($minutesAgo)->getPreciseTimestamp(6),
            'name' => 'orders:export', 'expression' => $schedule, 'outcome' => $outcome,
        ];
        $record = json_decode(eventRecord('scheduled_task', $changes), associative: true);
        unset($record['duration']);

        return json_encode([...$record, ...($duration === null ? [] : ['duration' => $duration])]);
    };

    storeRecords($environment, [
        $record(4, '* * * * *', 'processed', 1_000_000),
        $record(3, '* * * * *', 'failed', 3_000_000),
        // In the background.
        $record(2, '* * * * *', 'processed', null),
        $record(1, '* * * * *', 'skipped', null),
        // The same command on another schedule.
        $record(1, '0 3 * * *', 'skipped', null),
    ]);

    $props = eventPage($user, "/environments/{$environment->uuid}/scheduled-tasks?period={$period}");

    expect($props['summary'])->toBe([
        'events' => 5, 'timed' => 2, 'processed' => 2, 'skipped' => 2, 'failed' => 1, 'average' => 2_000_000, 'p95' => 3_000_000,
        'previous' => 0,
    ])->and(array_map(array_sum(...), $props['chart']['series']))->toBe(['processed' => 2, 'skipped' => 2, 'failed' => 1])
        ->and(array_map(fn (array $row): array => array_diff_key($row, ['id' => 0]), $props['table']['rows']))->toBe([
            [
                'task' => 'orders:export', 'schedule' => '* * * * *', 'processed' => 2, 'skipped' => 1, 'failed' => 1,
                'average' => 2_000_000, 'last_run' => now()->subMinutes(2)->format('Y-m-d\TH:i:s.u\Z'),
            ],
            [
                'task' => 'orders:export', 'schedule' => '0 3 * * *', 'processed' => 0, 'skipped' => 1, 'failed' => 0,
                'average' => null, 'last_run' => null,
            ],
        ]);
})->with(['1H', '24H']);
