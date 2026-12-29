<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Str;

it('partitions by day and orders by environment, group and time', function (): void {
    [$table] = $this->clickHouseRows(<<<'SQL'
        SELECT engine, partition_key, sorting_key, engine_full
        FROM system.tables
        WHERE database = currentDatabase() AND name = 'request_events'
        SQL);

    expect($table['engine'])->toBe('MergeTree')
        ->and($table['partition_key'])->toBe('toDate(timestamp)')
        ->and($table['sorting_key'])->toBe('environment_uuid, group_hash, timestamp')
        ->and($table['engine_full'])
        ->toContain('ttl_only_drop_parts = 1')
        ->toContain('non_replicated_deduplication_window = 1000')
        ->toContain('fsync_after_insert = 1')
        ->toContain('fsync_part_directory = 1')
        ->toContain('materialize_ttl_recalculate_only = 1');
});

it('stores rows a day apart in two partitions', function (): void {
    $environmentUuid = (string) Str::uuid();
    $midnight = now()->addDay()->startOfDay();
    $before = $midnight->copy()->subMicrosecond();

    $row = fn (string $timestamp): array => [
        'environment_uuid' => $environmentUuid,
        'group_hash' => hash('xxh128', $timestamp),
        'timestamp' => $timestamp,
        'trace_id' => (string) Str::uuid7(),
        'execution_id' => (string) Str::uuid7(),
        'user' => '',
        'duration' => 48213,
        'method' => 'GET',
        'domain' => '',
        'path' => '/products/{product}',
        'status' => 200,
    ];

    app(ClickHouse::class)->insert(
        'request_events',
        [$row($before->format('Y-m-d H:i:s.u')), $row($midnight->format('Y-m-d H:i:s.u'))],
        Str::uuid7().':request_events',
    );

    $rows = $this->clickHouseRows(<<<SQL
        SELECT _partition_id AS partition, toString(timestamp) AS timestamp
        FROM request_events WHERE environment_uuid = '{$environmentUuid}' ORDER BY timestamp
        SQL);

    expect($rows)->toBe([
        ['partition' => $before->format('Ymd'), 'timestamp' => $before->format('Y-m-d H:i:s.u')],
        ['partition' => $midnight->format('Ymd'), 'timestamp' => $midnight->format('Y-m-d H:i:s.u')],
    ]);
});

it('stores rows of more than 100 days once when the same insert is sent twice', function (): void {
    $environmentUuid = (string) Str::uuid();
    $token = Str::uuid7().':request_events';
    $rows = array_map(fn (int $day): array => [
        'environment_uuid' => $environmentUuid,
        'group_hash' => hash('xxh128', ''),
        'timestamp' => now()->addDays($day)->format('Y-m-d H:i:s'),
    ], range(1, 120));

    $stored = fn (): array => $this->clickHouseRows(<<<SQL
        SELECT toUInt32(count()) AS rows, toUInt32(uniqExact(_partition_id)) AS days
        FROM request_events WHERE environment_uuid = '{$environmentUuid}'
        SQL);

    app(ClickHouse::class)->insert('request_events', $rows, $token);
    expect($stored())->toBe([['rows' => 120, 'days' => 120]]);

    app(ClickHouse::class)->insert('request_events', $rows, $token);
    expect($stored())->toBe([['rows' => 120, 'days' => 120]]);
});
