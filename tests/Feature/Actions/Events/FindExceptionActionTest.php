<?php

declare(strict_types=1);

use App\Actions\Events\FindExceptionAction;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

it('finds the message and the frames of exactly one exception', function (): void {
    $environment = Environment::factory()->create();
    $execution = (string) Str::uuid7(now());
    $moment = (int) now()->getPreciseTimestamp(6);
    $frames = [
        ['file' => 'app/Orders.php', 'line' => 12, 'class' => 'App\Orders', 'function' => '{closure}'],
        ['file' => 'public/index.php', 'line' => 17, 'class' => '', 'function' => ''],
    ];
    $row = fn (int $moment, string $frames, array $changes = []): array => [
        'environment_uuid' => $environment->uuid, 'group_hash' => md5('1'), 'execution_id' => $execution, 'frames' => $frames, 'message' => "At {$moment}",
        'timestamp' => gmdate('Y-m-d H:i:s', intdiv($moment, 1_000_000)).sprintf('.%06d', $moment % 1_000_000), ...$changes,
    ];
    $other = fn (string $file): string => json_encode([[...$frames[0], 'file' => $file]]);
    app(ClickHouse::class)->insert('exception_events', [
        $row($moment, json_encode($frames)),
        // One microsecond later in the same execution, and at the same time in another group or execution.
        $row($moment + 1, $other('later.php')),
        $row($moment, $other('group.php'), ['group_hash' => md5('2')]),
        $row($moment, $other('execution.php'), ['execution_id' => 'another']),
        // Stored by an older beacon.
        $row($moment + 2, ''),
    ], Str::uuid7().':exception_events');
    $find = fn (int $moment, string $execution, string $group = '1'): array => app(FindExceptionAction::class)(
        EventScope::forEnvironment($environment), md5($group), $execution, $moment,
    );

    expect($find($moment, $execution))->toBe(['message' => "At {$moment}", 'frames' => $frames])
        ->and($find($moment + 1, $execution)['frames'][0]['file'])->toBe('later.php')
        ->and($find($moment, $execution, '2')['frames'][0]['file'])->toBe('group.php')
        ->and($find($moment, 'another')['frames'][0]['file'])->toBe('execution.php')
        ->and($find($moment + 2, $execution))->toBe(['message' => 'At '.($moment + 2), 'frames' => []])
        ->and($find($moment + 3, $execution))->toBe(['message' => null, 'frames' => []])
        ->and($find($moment, 'unknown'))->toBe(['message' => null, 'frames' => []]);
});
