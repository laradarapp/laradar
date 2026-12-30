<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

dataset('event tables', [
    'request_events',
    'query_events',
    'outgoing_request_events',
    'exception_events',
    'cache_events',
    'log_events',
    'queued_job_events',
    'job_attempt_events',
    'command_events',
    'scheduled_task_events',
    'mail_events',
    'notification_events',
]);

beforeEach(function (): void {
    $this->environmentUuid = (string) Str::uuid();

    // Only the columns that every event table has. The others take their defaults.
    $this->row = fn (string $table, DateTimeInterface $time): array => [
        'environment_uuid' => $this->environmentUuid,
        ...($table === 'log_events' ? [] : ['group_hash' => hash('xxh128', '')]),
        'timestamp' => $time->format('Y-m-d H:i:s.u'),
        'trace_id' => (string) Str::uuid7(),
        'execution_id' => (string) Str::uuid7(),
        'user' => '1',
        'duration' => 48213,
    ];
});

it('partitions by day and orders by environment, group and time', function (string $name): void {
    [$table] = $this->clickHouseRows(<<<SQL
        SELECT engine, partition_key, sorting_key, engine_full
        FROM system.tables
        WHERE database = currentDatabase() AND name = '{$name}'
        SQL);

    expect($table['engine'])->toBe('MergeTree')
        ->and($table['partition_key'])->toBe('toDate(timestamp)')
        ->and($table['sorting_key'])
        ->toBe($name === 'log_events' ? 'environment_uuid, timestamp' : 'environment_uuid, group_hash, timestamp')
        ->and($table['engine_full'])
        ->toContain('ttl_only_drop_parts = 1')
        ->toContain('non_replicated_deduplication_window = 1000')
        ->toContain('fsync_after_insert = 1')
        ->toContain('fsync_part_directory = 1')
        ->toContain('materialize_ttl_recalculate_only = 1');
})->with('event tables');

it('stores rows a day apart in two partitions', function (string $table): void {
    $midnight = now()->addDay()->startOfDay();
    $before = $midnight->copy()->subMicrosecond();

    app(ClickHouse::class)->insert(
        $table,
        [($this->row)($table, $before), ($this->row)($table, $midnight)],
        Str::uuid7().":{$table}",
    );

    $rows = $this->clickHouseRows(<<<SQL
        SELECT _partition_id AS partition, toString(timestamp) AS timestamp
        FROM {$table} WHERE environment_uuid = '{$this->environmentUuid}' ORDER BY timestamp
        SQL);

    expect($rows)->toBe([
        ['partition' => $before->format('Ymd'), 'timestamp' => $before->format('Y-m-d H:i:s.u')],
        ['partition' => $midnight->format('Ymd'), 'timestamp' => $midnight->format('Y-m-d H:i:s.u')],
    ]);
})->with('event tables');

it('stores rows of more than 100 days once when the same insert is sent twice', function (string $table): void {
    $token = Str::uuid7().":{$table}";
    $rows = array_map(fn (int $day): array => ($this->row)($table, now()->addDays($day)), range(1, 120));

    $stored = fn (): array => $this->clickHouseRows(<<<SQL
        SELECT toUInt32(count()) AS rows, toUInt32(uniqExact(_partition_id)) AS days
        FROM {$table} WHERE environment_uuid = '{$this->environmentUuid}'
        SQL);

    try {
        app(ClickHouse::class)->insert($table, $rows, $token);
        expect($stored())->toBe([['rows' => 120, 'days' => 120]]);

        app(ClickHouse::class)->insert($table, $rows, $token);
        expect($stored())->toBe([['rows' => 120, 'days' => 120]]);
    } finally {
        $this->emptyTables($table, 'event_rollups');
    }
})->with(['request_events', 'cache_events']);

it('has one way to insert into any table, which allows any number of days', function (): void {
    $inserts = [];

    foreach (File::allFiles(app_path()) as $file) {
        if (preg_match('/insert into \S+ \S+|streamWrite\(/i', $file->getContents())) {
            $inserts[$file->getRelativePathname()] = $file->getContents();
        }
    }

    expect(array_keys($inserts))->toBe(['Services/ClickHouse/ClickHouse.php'])
        ->and(preg_match_all('/streamWrite\(/', $inserts['Services/ClickHouse/ClickHouse.php']))->toBe(1)
        ->and($inserts['Services/ClickHouse/ClickHouse.php'])->toContain("'max_partitions_per_insert_block = 0, '");
});
