<?php

declare(strict_types=1);

use App\Actions\Ingest\FindMissingTablesAction;
use App\DTOs\Events\RequestEventDto;
use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->freezeTime();
    $this->environmentUuid = (string) Str::uuid();

    $this->request = fn (array $changes = []): array => (new RequestEventDto(...[
        'environmentUuid' => $this->environmentUuid,
        'timestamp' => (int) now()->getPreciseTimestamp(6),
        'traceId' => 'trace',
        'executionId' => (string) Str::uuid7(),
        'user' => '',
        'duration' => 1_000,
        'method' => 'GET',
        'domain' => '',
        'path' => '/',
        'status' => 200,
        'server' => '',
        ...$changes,
    ]))->toRow();

    // A row of any event table, of the last five hours.
    $this->randomRow = function (array $changes): array {
        $time = now()->subSeconds(random_int(0, 5 * 3_600))->addMicroseconds(random_int(0, 999_999));

        return [
            'environment_uuid' => $this->environmentUuid,
            'group_hash' => md5((string) random_int(1, 3)),
            'timestamp' => $time->format('Y-m-d H:i:s.u'),
            ...$changes,
        ];
    };
});

it('is partitioned by day and keeps every durability setting', function (): void {
    [$table] = $this->clickHouseRows(<<<'SQL'
        SELECT engine, partition_key, sorting_key, engine_full
        FROM system.tables
        WHERE database = currentDatabase() AND name = 'event_rollups'
        SQL);

    expect($table['engine'])->toBe('AggregatingMergeTree')
        ->and($table['partition_key'])->toBe('toDate(bucket)')
        ->and($table['sorting_key'])->toBe('environment_uuid, source, group_hash, outcome, bucket')
        ->and($table['engine_full'])
        ->toContain('ttl_only_drop_parts = 1')
        ->toContain('non_replicated_deduplication_window = 14000')
        ->toContain('fsync_after_insert = 1')
        ->toContain('fsync_part_directory = 1')
        ->toContain('materialize_ttl_recalculate_only = 1');
});

it('summarises requests by status class', function (int $status, string $outcome): void {
    app(ClickHouse::class)->insert(
        'request_events',
        [($this->request)(['method' => 'POST', 'domain' => 'api.example.com', 'path' => '/orders', 'status' => $status])],
        Str::uuid7().':request_events',
    );

    expect($this->clickHouseRows(<<<SQL
        SELECT source, outcome, labels, toUInt32(events) AS events, toUnixTimestamp(bucket) AS bucket
        FROM event_rollups WHERE environment_uuid = '{$this->environmentUuid}'
        SQL))->toBe([[
        'source' => 'request',
        'outcome' => $outcome,
        'labels' => ['POST', 'api.example.com', '/orders'],
        'events' => 1,
        'bucket' => now()->startOfHour()->getTimestamp(),
    ]]);
})->with([
    [99, 'other'], [100, '1xx'], [199, '1xx'], [200, '2xx'], [299, '2xx'], [300, '3xx'], [399, '3xx'],
    [400, '4xx'], [499, '4xx'], [500, '5xx'], [599, '5xx'], [600, 'other'],
]);

it('counts each signed-in user once and guests never', function (): void {
    foreach ([['1', '2', ''], ['1', '', ''], ['', '3', '1']] as $users) {
        app(ClickHouse::class)->insert(
            'request_events',
            array_map(fn (string $user): array => ($this->request)(['user' => $user]), $users),
            Str::uuid7().':request_events',
        );
    }

    expect($this->clickHouseRows(<<<SQL
        SELECT toUInt32(uniqMerge(unique_users)) AS users, toUInt32(sum(events)) AS events
        FROM event_rollups WHERE environment_uuid = '{$this->environmentUuid}' AND source = 'request'
        SQL))->toBe([['users' => 3, 'events' => 9]])
        ->and($this->clickHouseRows(<<<SQL
            SELECT any(r.labels) AS labels, group_hash, toUInt32(sum(r.events)) AS events
            FROM event_rollups AS r WHERE environment_uuid = '{$this->environmentUuid}' AND source = 'user'
            GROUP BY group_hash ORDER BY labels
            SQL))->toBe([
            ['labels' => ['1'], 'group_hash' => md5('1'), 'events' => 3],
            ['labels' => ['2'], 'group_hash' => md5('2'), 'events' => 1],
            ['labels' => ['3'], 'group_hash' => md5('3'), 'events' => 1],
        ]);
});

it('keeps the most recent message whatever the order of arrival', function (): void {
    $insert = fn (string $message, int $minutesAgo) => app(ClickHouse::class)->insert('event_rollups', [[
        'environment_uuid' => $this->environmentUuid,
        'source' => 'exception',
        'group_hash' => md5(''),
        'bucket' => now()->startOfHour()->format('Y-m-d H:i:s'),
        'latest_message' => [now()->subMinutes($minutesAgo)->format('Y-m-d H:i:s.u'), $message],
    ]], Str::uuid7().':event_rollups');
    $insert('b, in the middle', 2);
    $insert('a, the newest', 1);
    $insert('c, the oldest', 3);

    $latest = fn (): array => $this->clickHouseRows(<<<SQL
        SELECT tupleElement(max(latest_message), 2) AS message
        FROM event_rollups WHERE environment_uuid = '{$this->environmentUuid}'
        SQL);

    expect($latest())->toBe([['message' => 'a, the newest']]);

    app(ClickHouse::class)->statement('OPTIMIZE TABLE event_rollups FINAL');

    expect($latest())->toBe([['message' => 'a, the newest']]);
});

it('labels each group', function (string $table, array $row, string $source, string $outcome, array $labels): void {
    app(ClickHouse::class)->insert($table, [[
        'environment_uuid' => $this->environmentUuid, 'timestamp' => now()->format('Y-m-d H:i:s.u'), ...$row,
    ]], Str::uuid7().":{$table}");

    expect($this->clickHouseRows(<<<SQL
        SELECT outcome, labels, toUInt32(events) AS events
        FROM event_rollups WHERE environment_uuid = '{$this->environmentUuid}' AND source = '{$source}'
        SQL))->toBe([['outcome' => $outcome, 'labels' => $labels, 'events' => 1]]);
})->with([
    'query' => ['query_events', ['sql' => 'select 1', 'connection' => 'pgsql'], 'query', '', ['select 1', 'pgsql']],
    'outgoing request' => ['outgoing_request_events', ['host' => 'example.com', 'status' => 201], 'outgoing_request', '2xx', ['example.com']],
    'outgoing request without a response' => ['outgoing_request_events', ['host' => 'example.com', 'status' => 0], 'outgoing_request', 'failed', ['example.com']],
    'unhandled exception' => ['exception_events', ['class' => 'A\B', 'file' => 'app/C.php', 'line' => 7], 'exception', 'unhandled', ['A\B', 'app/C.php:7']],
    'exception of a user' => ['exception_events', ['user' => '1207'], 'user', 'exception', ['1207']],
    'cache event' => ['cache_events', ['event' => 'write_failed', 'key' => 'a:b'], 'cache_event', 'write_failed', ['a:b']],
    'log line' => ['log_events', ['level' => 'CRITICAL'], 'log', 'error', []],
    'queued job' => ['queued_job_events', ['class' => 'A\B', 'queue' => 'high'], 'job', 'queued', ['A\B', 'high']],
    'job attempt' => ['job_attempt_events', ['class' => 'A\B', 'queue' => 'high', 'outcome' => 'released'], 'job', 'released', ['A\B', 'high']],
    'command' => ['command_events', ['name' => 'a:b', 'outcome' => 'failed'], 'command', 'failed', ['a:b']],
    'scheduled task' => ['scheduled_task_events', ['name' => 'a:b', 'expression' => '* * * * *', 'outcome' => 'processed', 'is_timed' => 1], 'scheduled_task', 'processed', ['a:b', '* * * * *']],
    'scheduled task without a duration' => ['scheduled_task_events', ['name' => 'a:b', 'expression' => '* * * * *', 'outcome' => 'processed'], 'scheduled_task', 'processed_untimed', ['a:b', '* * * * *']],
    'failed scheduled task without a duration' => ['scheduled_task_events', ['name' => 'a:b', 'expression' => '* * * * *', 'outcome' => 'failed'], 'scheduled_task', 'failed_untimed', ['a:b', '* * * * *']],
    'skipped scheduled task' => ['scheduled_task_events', ['name' => 'a:b', 'expression' => '* * * * *', 'outcome' => 'skipped'], 'scheduled_task', 'skipped', ['a:b', '* * * * *']],
    'mail' => ['mail_events', ['class' => 'A\B'], 'mail', '', ['A\B']],
    'notification' => ['notification_events', ['class' => 'A\B', 'channel' => 'slack'], 'notification', '', ['A\B', 'slack']],
]);

it('summarises the users and the most recent message of an exception', function (): void {
    foreach ([['1', 'newest', 1], ['1', 'older', 2], ['', 'zz oldest', 3]] as [$user, $message, $secondsAgo]) {
        app(ClickHouse::class)->insert('exception_events', [[
            'environment_uuid' => $this->environmentUuid,
            'timestamp' => now()->subSeconds($secondsAgo)->format('Y-m-d H:i:s.u'),
            'user' => $user,
            'message' => $message,
        ]], Str::uuid7().':exception_events');
    }

    expect($this->clickHouseRows(<<<SQL
        SELECT source, toUInt32(sum(r.events)) AS events, toUInt32(uniqMerge(r.unique_users)) AS users,
               tupleElement(max(r.latest_message), 2) AS message
        FROM event_rollups AS r WHERE environment_uuid = '{$this->environmentUuid}' GROUP BY source ORDER BY source
        SQL))->toBe([
        ['source' => 'exception', 'events' => 3, 'users' => 1, 'message' => 'newest'],
        ['source' => 'user', 'events' => 2, 'users' => 0, 'message' => ''],
    ]);
});

/**
 * Each source adds its name in the summary; its raw events in SQL, with their group, outcome, time and duration; and
 * for each table it is fed from, the changes that make a random row of the common ones.
 */
dataset('summarised events', [
    'request' => [
        'request',
        "SELECT environment_uuid, group_hash, timestamp, duration,
                if(intDiv(status, 100) BETWEEN 1 AND 5, concat(toString(intDiv(status, 100)), 'xx'), 'other') AS outcome
         FROM request_events",
        ['request_events' => fn (): array => [
            'duration' => random_int(0, 5_000_000), 'status' => random_int(90, 610),
        ]],
    ],
    'user' => [
        'user',
        "SELECT environment_uuid, lower(hex(MD5(user))) AS group_hash, timestamp, duration, 'request' AS outcome
         FROM request_events WHERE user != ''
         UNION ALL
         SELECT environment_uuid, lower(hex(MD5(user))) AS group_hash, timestamp, duration, 'exception' AS outcome
         FROM exception_events WHERE user != ''",
        [
            'request_events' => fn (): array => ['duration' => random_int(0, 5_000_000), 'user' => (string) random_int(1, 9)],
            'exception_events' => fn (): array => ['user' => (string) random_int(1, 9)],
        ],
    ],
    'query' => [
        'query',
        "SELECT environment_uuid, group_hash, timestamp, duration, '' AS outcome FROM query_events",
        ['query_events' => fn (): array => ['duration' => random_int(0, 5_000_000)]],
    ],
    'outgoing_request' => [
        'outgoing_request',
        "SELECT environment_uuid, group_hash, timestamp, duration,
                multiIf(status = 0, 'failed', intDiv(status, 100) BETWEEN 1 AND 5,
                        concat(toString(intDiv(status, 100)), 'xx'), 'other') AS outcome
         FROM outgoing_request_events",
        ['outgoing_request_events' => fn (): array => [
            'duration' => random_int(0, 5_000_000), 'status' => random_int(0, 3) === 0 ? 0 : random_int(90, 610),
        ]],
    ],
    'exception' => [
        'exception',
        "SELECT environment_uuid, group_hash, timestamp, duration, if(handled, 'handled', 'unhandled') AS outcome
         FROM exception_events",
        ['exception_events' => fn (): array => ['handled' => random_int(0, 1)]],
    ],
    'cache_event' => [
        'cache_event',
        'SELECT environment_uuid, group_hash, timestamp, duration, event AS outcome FROM cache_events',
        ['cache_events' => fn (): array => [
            'event' => Arr::random(['hit', 'miss', 'write', 'delete', 'write_failed', 'delete_failed']),
        ]],
    ],
    'log' => [
        'log',
        "SELECT environment_uuid, repeat('0', 32) AS group_hash, timestamp, duration,
                transform(level, ['emergency', 'alert', 'critical', 'error', 'warning'],
                          ['error', 'error', 'error', 'error', 'warning'], 'info') AS outcome
         FROM log_events",
        ['log_events' => fn (): array => [
            'level' => Arr::random(['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'other']),
        ]],
    ],
    'job' => [
        'job',
        "SELECT environment_uuid, group_hash, timestamp, duration, 'queued' AS outcome FROM queued_job_events
         UNION ALL
         SELECT environment_uuid, group_hash, timestamp, duration, outcome FROM job_attempt_events",
        [
            'queued_job_events' => fn (): array => [],
            'job_attempt_events' => fn (): array => [
                'duration' => random_int(0, 5_000_000), 'outcome' => Arr::random(['processed', 'released', 'failed']),
            ],
        ],
    ],
    'command' => [
        'command',
        'SELECT environment_uuid, group_hash, timestamp, duration, outcome FROM command_events',
        ['command_events' => fn (): array => [
            'duration' => random_int(0, 5_000_000), 'outcome' => Arr::random(['successful', 'failed']),
        ]],
    ],
    'scheduled_task' => [
        'scheduled_task',
        "SELECT environment_uuid, group_hash, timestamp, duration,
                multiIf(outcome = 'skipped', 'skipped', is_timed = 1, toString(outcome),
                        outcome = 'failed', 'failed_untimed', 'processed_untimed') AS outcome
         FROM scheduled_task_events",
        ['scheduled_task_events' => fn (): array => Arr::random([
            ['duration' => random_int(0, 5_000_000), 'is_timed' => 1, 'outcome' => 'processed'],
            ['duration' => random_int(0, 5_000_000), 'is_timed' => 1, 'outcome' => 'failed'],
            ['outcome' => 'processed'],
            ['outcome' => 'failed'],
            ['outcome' => 'skipped'],
        ])],
    ],
    'mail' => [
        'mail',
        "SELECT environment_uuid, group_hash, timestamp, duration, '' AS outcome FROM mail_events",
        ['mail_events' => fn (): array => ['duration' => random_int(0, 5_000_000)]],
    ],
    'notification' => [
        'notification',
        "SELECT environment_uuid, group_hash, timestamp, duration, '' AS outcome FROM notification_events",
        ['notification_events' => fn (): array => ['duration' => random_int(0, 5_000_000)]],
    ],
]);

it('agrees with the raw events', function (string $source, string $raw, array $tables): void {
    // Several inserts, so that the summary has parts to merge.
    foreach (range(1, 3) as $insert) {
        foreach ($tables as $table => $changes) {
            app(ClickHouse::class)->insert(
                $table,
                array_map(fn (): array => Arr::except(
                    ($this->randomRow)($changes()),
                    $table === 'log_events' ? ['group_hash'] : [],
                ), range(1, 500)),
                Str::uuid7().":{$table}",
            );
        }
    }

    $expected = $this->clickHouseRows(<<<SQL
        SELECT group_hash, outcome, toUnixTimestamp(toStartOfHour(timestamp)) AS hour,
               count() AS events, sum(duration) AS duration_sum, max(duration) AS duration_max, max(timestamp) AS last_seen
        FROM ({$raw}) WHERE environment_uuid = '{$this->environmentUuid}'
        GROUP BY group_hash, outcome, hour ORDER BY group_hash, outcome, hour
        SQL);

    $summary = $this->clickHouseRows(<<<SQL
        SELECT group_hash, outcome, toUnixTimestamp(bucket) AS hour, sum(r.events) AS events,
               sum(r.duration_sum) AS duration_sum, max(r.duration_max) AS duration_max, max(r.last_seen) AS last_seen
        FROM event_rollups AS r WHERE environment_uuid = '{$this->environmentUuid}' AND source = '{$source}'
        GROUP BY group_hash, outcome, hour ORDER BY group_hash, outcome, hour
        SQL);

    expect($summary)->toBe($expected)
        ->and(count($expected))->toBeGreaterThan(10)
        ->and(array_sum(array_column($expected, 'events')))->toBe(1_500 * count($tables));
})->with('summarised events');

it('is the same when it is made again from the events', function (string $source, string $raw, array $tables, int $slices): void {
    foreach ($tables as $table => $changes) {
        app(ClickHouse::class)->insert(
            $table,
            array_map(fn (): array => Arr::except(
                ($this->randomRow)([...$changes(), 'execution_id' => (string) Str::uuid7()]),
                $table === 'log_events' ? ['group_hash'] : [],
            ), range(1, 500)),
            Str::uuid7().":{$table}",
        );
    }

    $clickHouse = app(ClickHouse::class);
    $summary = fn (): array => $this->clickHouseRows(<<<SQL
        SELECT source, group_hash, outcome, toUnixTimestamp(bucket) AS hour, any(r.labels) AS labels, sum(r.events) AS events,
               sum(r.duration_sum) AS duration_sum, max(r.duration_max) AS duration_max, max(r.last_seen) AS last_seen,
               uniqMerge(r.unique_users) AS users, max(r.latest_message) AS latest_message,
               arrayMap(x -> round(x), quantilesTDigestMerge(0.95, 0.99)(r.duration_quantiles)) AS quantiles
        FROM event_rollups AS r WHERE environment_uuid = '{$this->environmentUuid}'
        GROUP BY source, group_hash, outcome, hour ORDER BY source, group_hash, outcome, hour
        SQL);
    $before = $summary();
    $hours = array_values(array_unique(array_column($before, 'hour')));
    $sources = array_values(array_unique(array_column($before, 'source')));
    $days = [];

    foreach ($hours as $hour) {
        $days[gmdate('Y-m-d', $hour)][] = $hour;
    }

    $clickHouse->deleteSummary([$this->environmentUuid], $sources, $hours, (string) Str::uuid7());

    while ($clickHouse->unfinishedStatements() !== []) {
        usleep(5_000);
    }

    expect($clickHouse->countSummary([$this->environmentUuid], $sources, $hours))->toBe(0);

    foreach (FindMissingTablesAction::SOURCES as $view => [$table, $viewSource]) {
        if (in_array($viewSource, $sources, true)) {
            foreach ($days as $hoursOfDay) {
                // Lines of a log have no group, by which the others are divided.
                if ($viewSource === 'log') {
                    foreach (array_chunk($hoursOfDay, (int) ceil(count($hoursOfDay) / $slices)) as $some) {
                        $clickHouse->rebuildSummary($view, $table, $viewSource, [$this->environmentUuid], $some, (string) Str::uuid7());
                    }

                    continue;
                }

                for ($slice = 0; $slice < $slices; $slice++) {
                    $clickHouse->rebuildSummary(
                        $view, $table, $viewSource, [$this->environmentUuid], $hoursOfDay, (string) Str::uuid7(), $slices, $slice,
                    );
                }
            }
        }
    }

    $after = $summary();

    expect(count($before))->toBeGreaterThan(5)
        ->and(Arr::map($after, fn (array $row): array => Arr::except($row, 'quantiles')))
        ->toBe(Arr::map($before, fn (array $row): array => Arr::except($row, 'quantiles')));

    foreach ($before as $index => $row) {
        foreach ($row['quantiles'] as $position => $quantile) {
            // ClickHouse reads the events in another order.
            expect($after[$index]['quantiles'][$position])->toEqualWithDelta($quantile, 1 + 0.01 * $quantile);
        }
    }
})->with('summarised events')->with(['at once' => 1, 'in three parts' => 3]);

it('reads only the events of the batch for it, and stores nothing else when that fails', function (string $view, string $table, string $source): void {
    $others = (string) Str::uuid();
    $hour = now()->startOfHour()->getTimestamp();
    $fill = fn (string $environmentUuid, int $count) => app(ClickHouse::class)->statement(
        "INSERT INTO {$table} (environment_uuid, timestamp, user)
        SELECT '{$environmentUuid}', toDateTime64({$hour}, 6, 'UTC'), '7' FROM numbers({$count})",
    );
    $fill($others, 50_000);
    $fill($this->environmentUuid, 3);
    $summarised = fn (string $environmentUuid): int => (int) $this->clickHouseRows(
        "SELECT sum(events) AS number FROM event_rollups WHERE environment_uuid = '{$environmentUuid}' AND source = '{$source}'",
    )[0]['number'];
    $client = $this->watchClickHouse();
    $rebuild = fn () => app(ClickHouse::class)->rebuildSummary($view, $table, $source, [$this->environmentUuid], [$hour], (string) Str::uuid7());

    try {
        $rebuild();

        expect((int) $client->answer->summary('read_rows'))->toBeGreaterThan(0)->toBeLessThan(40_000)
            // Nothing was deleted before.
            ->and($summarised($this->environmentUuid))->toBe(6)
            ->and($summarised($others))->toBe(50_000);

        // A filter that lets nothing through shows whether ClickHouse applies it. It does not say when a name is unknown, and
        // then the condition outside still keeps the events of others out.
        $filterBy = fn (string $name): Closure => fn (string $sql): string => preg_replace(
            '/additional_table_filters = \\{.*\\}/s', "additional_table_filters = {'{$name}': '0'}", $sql,
        );
        $client->before = $filterBy($table);
        $rebuild();

        expect($summarised($this->environmentUuid))->toBe(6);

        $client->before = $filterBy('unknown');
        $rebuild();

        expect($summarised($this->environmentUuid))->toBe(9)
            ->and($summarised($others))->toBe(50_000);
    } finally {
        $this->emptyTables($table);
    }
})->with(array_map(
    fn (string $view, array $reads): array => [$view, ...$reads],
    array_keys(FindMissingTablesAction::SOURCES), FindMissingTablesAction::SOURCES,
));

it('is filled by the views that the drainer knows, each from its table and with its source', function (): void {
    $views = [];

    foreach ($this->clickHouseRows(<<<'SQL'
        SELECT name, as_select, create_table_query FROM system.tables
        WHERE database = currentDatabase() AND engine = 'MaterializedView' AND position(create_table_query, '.event_rollups') > 0
        SQL) as $view) {
        preg_match('/FROM \w+\.(\w+)/', $view['as_select'], $table);
        preg_match("/'(\w+)' AS source/", $view['as_select'], $source);
        $views[$view['name']] = [$table[1], $source[1]];
    }

    expect($views)->toEqualCanonicalizing(FindMissingTablesAction::SOURCES)
        ->and(array_keys($views))->toEqualCanonicalizing(array_keys(FindMissingTablesAction::SOURCES))
        ->and(array_keys(FindMissingTablesAction::SOURCES))->toBe(FindMissingTablesAction::VIEWS);
});
