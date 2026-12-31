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

it('finds the rows of an execution through an index', function (string $table): void {
    [$index] = $this->clickHouseRows(<<<SQL
        SELECT expr, type_full, toUInt32(granularity) AS granularity FROM system.data_skipping_indices
        WHERE database = currentDatabase() AND table = '{$table}' AND name = 'execution_id'
        SQL);
    app(ClickHouse::class)->insert($table, [$row = ($this->row)($table, now())], Str::uuid7().":{$table}");

    $explained = implode("\n", array_column($this->clickHouseRows(<<<SQL
        EXPLAIN indexes = 1 SELECT count() FROM {$table}
        WHERE environment_uuid = '{$this->environmentUuid}' AND execution_id = '{$row['execution_id']}'
        SETTINGS use_query_condition_cache = 0
        SQL), 'explain'));

    expect($index)->toBe(['expr' => 'execution_id', 'type_full' => 'bloom_filter(0.001)', 'granularity' => 1])
        ->and($explained)->toMatch('/Skip[\s│]+Name: execution_id/u');
})->with('event tables');

it('builds the index for the parts that were there before it', function (): void {
    // The statements of the migrations, for a copy of the table.
    $statements = array_map(function (string $migration): string {
        preg_match("/<<<'SQL'\n(.*?)\n\s*SQL/s", File::get(glob(database_path("migrations/*_{$migration}.php"))[0]), $matches);

        return str_replace('query_events', 'query_events_copy', trim($matches[1]));
    }, ['index_query_events_by_execution', 'build_execution_index_of_query_events']);
    $part = fn (): array => $this->clickHouseRows(<<<'SQL'
        SELECT min_block_number AS block, secondary_indices_compressed_bytes > 0 AS has_index FROM system.parts
        WHERE database = currentDatabase() AND table = 'query_events_copy' AND active
        SQL);
    $clickHouse = app(ClickHouse::class);

    try {
        $clickHouse->statement('CREATE TABLE query_events_copy AS query_events');
        $clickHouse->statement('ALTER TABLE query_events_copy DROP INDEX execution_id');
        $clickHouse->insert('query_events_copy', [($this->row)('query_events', now())], Str::uuid7().':query_events_copy');
        [$before] = $part();
        expect($before['has_index'])->toBe(0);

        // Each can be repeated, as after a failure.
        foreach ([$statements[0], ...$statements, $statements[1]] as $statement) {
            $clickHouse->statement($statement);
        }

        $giveUpAt = microtime(true) + 10;

        do {
            usleep(50_000);
            $after = $part();
        } while ($after[0]['has_index'] === 0 && microtime(true) < $giveUpAt);

        expect($after)->toBe([['block' => $before['block'], 'has_index' => 1]]);
    } finally {
        $clickHouse->statement('DROP TABLE IF EXISTS query_events_copy SYNC');
    }
});

it('builds the index in every table', function (string $table): void {
    $statements = array_map(
        fn (string $path): string => File::get($path),
        glob(database_path("migrations/2026_12_31_*_of_{$table}.php")),
    );

    expect($statements)->toHaveCount(1)
        ->and($statements[0])->toContain("ALTER TABLE {$table} MATERIALIZE INDEX IF EXISTS execution_id\n");
})->with('event tables');

it('adds the columns of what ran an event, its attempt, server and frames', function (string $table, array $columns): void {
    $found = fn (): array => array_column($this->clickHouseRows(<<<SQL
        SELECT name, type, default_expression FROM system.columns
        WHERE database = currentDatabase() AND table = '{$table}'
            AND name IN ('execution_type', 'execution_name', 'attempt', 'server', 'frames')
        SQL), null, 'name');
    $expected = array_combine($columns, array_map(fn (string $name): array => ['name' => $name, ...match ($name) {
        'attempt' => ['type' => 'UInt32', 'default_expression' => '0'],
        'frames' => ['type' => 'String', 'default_expression' => "''"],
        default => ['type' => 'LowCardinality(String)', 'default_expression' => "''"],
    }], $columns));

    expect($found())->toEqual($expected);

    // The migration can be repeated, as after a failure.
    $paths = glob(database_path("migrations/2026_12_31_*_add_*_to_{$table}.php"));
    expect($paths)->toHaveCount(1);
    (require $paths[0])->up();
    (require $paths[0])->up();

    expect($found())->toEqual($expected);

    // A row without them, as from a record of an earlier beacon.
    app(ClickHouse::class)->insert($table, [($this->row)($table, now())], Str::uuid7().":{$table}");

    expect($this->clickHouseRows(
        'SELECT '.implode(', ', $columns)." FROM {$table} WHERE environment_uuid = '{$this->environmentUuid}'",
    ))->toEqual([array_combine($columns, array_map(fn (string $name): int|string => $name === 'attempt' ? 0 : '', $columns))]);
})->with([
    ['request_events', ['server']],
    ['query_events', ['execution_type', 'execution_name']],
    ['outgoing_request_events', ['execution_type', 'execution_name']],
    ['exception_events', ['execution_type', 'execution_name', 'frames']],
    ['cache_events', ['execution_type', 'execution_name']],
    ['queued_job_events', ['execution_type', 'execution_name']],
    ['job_attempt_events', ['execution_type', 'execution_name', 'attempt', 'server']],
    ['command_events', ['server']],
    ['scheduled_task_events', ['server']],
    ['mail_events', ['execution_type', 'execution_name']],
    ['notification_events', ['execution_type', 'execution_name']],
]);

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
