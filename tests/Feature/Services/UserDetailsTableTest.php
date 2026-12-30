<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->environmentUuid = (string) Str::uuid();

    $this->insert = fn (string $name, int $minutesAgo, ?string $token = null, ?string $environmentUuid = null) => app(ClickHouse::class)->insert(
        'user_details',
        [[
            'environment_uuid' => $environmentUuid ?? $this->environmentUuid,
            'user_id' => '1207',
            'name' => $name,
            'username' => 'zoe@example.com',
            'timestamp' => now()->subMinutes($minutesAgo)->format('Y-m-d H:i:s.u'),
        ]],
        $token ?? Str::uuid7().':user_details',
    );

    $this->names = fn (string $environmentUuid, string $final = 'FINAL'): array => array_column($this->clickHouseRows(
        "SELECT name FROM user_details {$final} WHERE environment_uuid = '{$environmentUuid}'",
    ), 'name');
});

it('replaces the row of each user that knew the same fields, and keeps every durability setting', function (): void {
    [$table] = $this->clickHouseRows(<<<'SQL'
        SELECT engine, partition_key, sorting_key, engine_full
        FROM system.tables
        WHERE database = currentDatabase() AND name = 'user_details'
        SQL);

    expect($table['engine'])->toBe('ReplacingMergeTree')
        ->and($table['partition_key'])->toBe('')
        ->and($table['sorting_key'])->toBe('environment_uuid, user_id, missing')
        ->and($table['engine_full'])
        ->toContain('ReplacingMergeTree(timestamp)')
        ->toContain('non_replicated_deduplication_window = 1000')
        ->toContain('fsync_after_insert = 1')
        ->toContain('fsync_part_directory = 1');
});

it('keeps the latest name when an older one arrives later', function (): void {
    ($this->insert)('Zoë Müller', 1);
    ($this->insert)('Zoë Meier', 2);

    expect(($this->names)($this->environmentUuid))->toBe(['Zoë Müller']);

    app(ClickHouse::class)->statement('OPTIMIZE TABLE user_details FINAL');

    expect(($this->names)($this->environmentUuid, ''))->toBe(['Zoë Müller']);
});

it('keeps the users of two environments apart, even with the same id', function (): void {
    $other = (string) Str::uuid();
    ($this->insert)('Zoë', 2);
    ($this->insert)('Adam', 1, environmentUuid: $other);

    expect(($this->names)($this->environmentUuid))->toBe(['Zoë'])
        ->and(($this->names)($other))->toBe(['Adam']);
});

it('stores a repeated insert once', function (): void {
    app(ClickHouse::class)->statement('SYSTEM STOP MERGES user_details');

    try {
        $token = Str::uuid7().':user_details';
        ($this->insert)('Zoë', 1, $token);
        ($this->insert)('Zoë', 1, $token);

        expect(($this->names)($this->environmentUuid, ''))->toBe(['Zoë']);
    } finally {
        app(ClickHouse::class)->statement('SYSTEM START MERGES user_details');
    }
});
