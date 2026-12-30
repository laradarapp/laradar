<?php

declare(strict_types=1);

use App\DTOs\Events\RequestEventDto;
use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->freezeTime();
    $this->environmentUuid = (string) Str::uuid();

    $this->request = fn (array $changes = []): array => (new RequestEventDto(...[
        'environmentUuid' => $this->environmentUuid,
        'timestamp' => (int) now()->getPreciseTimestamp(6),
        'traceId' => 'trace',
        'executionId' => (string) Str::uuid7(),
        'duration' => 1_000,
        'method' => 'GET',
        'domain' => '',
        'path' => '/',
        'status' => 200,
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
        ->toContain('non_replicated_deduplication_window = 8000')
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
            array_map(fn (string $user): array => [...($this->request)(), 'user' => $user], $users),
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
         FROM request_events WHERE user != ''",
        ['request_events' => fn (): array => ['duration' => random_int(0, 5_000_000), 'user' => (string) random_int(1, 9)]],
    ],
]);

it('agrees with the raw events', function (string $source, string $raw, array $tables): void {
    // Several inserts, so that the summary has parts to merge.
    foreach (range(1, 3) as $insert) {
        foreach ($tables as $table => $changes) {
            app(ClickHouse::class)->insert(
                $table,
                array_map(fn (): array => ($this->randomRow)($changes()), range(1, 500)),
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
