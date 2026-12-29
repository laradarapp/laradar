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
        ->toContain('non_replicated_deduplication_window = 1000')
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

/**
 * Each event type adds its table, the source name in the summary, its outcome in SQL and a random row.
 */
dataset('summarised events', [
    'request' => [
        'request_events',
        'request',
        "if(intDiv(status, 100) BETWEEN 1 AND 5, concat(toString(intDiv(status, 100)), 'xx'), 'other')",
        fn (Closure $request): array => $request([
            'timestamp' => (int) now()->subSeconds(random_int(0, 5 * 3_600))->getPreciseTimestamp(6) + random_int(0, 999_999),
            'duration' => random_int(0, 5_000_000),
            'path' => '/'.random_int(1, 3),
            'status' => random_int(90, 610),
        ]),
    ],
]);

it('agrees with the raw events', function (string $table, string $source, string $outcome, Closure $randomRow): void {
    // Several inserts, so that the summary has parts to merge.
    foreach (range(1, 3) as $insert) {
        $rows = array_map(fn (): array => $randomRow($this->request), range(1, 500));
        app(ClickHouse::class)->insert($table, $rows, Str::uuid7().":{$table}");
    }

    $raw = $this->clickHouseRows(<<<SQL
        SELECT group_hash, {$outcome} AS outcome, toUnixTimestamp(toStartOfHour(timestamp)) AS hour,
               count() AS events, sum(duration) AS duration_sum, max(duration) AS duration_max, max(timestamp) AS last_seen
        FROM {$table} WHERE environment_uuid = '{$this->environmentUuid}'
        GROUP BY group_hash, outcome, hour ORDER BY group_hash, outcome, hour
        SQL);

    $summary = $this->clickHouseRows(<<<SQL
        SELECT group_hash, outcome, toUnixTimestamp(bucket) AS hour, sum(r.events) AS events,
               sum(r.duration_sum) AS duration_sum, max(r.duration_max) AS duration_max, max(r.last_seen) AS last_seen
        FROM event_rollups AS r WHERE environment_uuid = '{$this->environmentUuid}' AND source = '{$source}'
        GROUP BY group_hash, outcome, hour ORDER BY group_hash, outcome, hour
        SQL);

    expect($summary)->toBe($raw)
        ->and(count($raw))->toBeGreaterThan(50)
        ->and(array_sum(array_column($raw, 'events')))->toBe(1_500);
})->with('summarised events');
