<?php

declare(strict_types=1);

use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\DrainSealedBatchAction;
use App\Actions\Ingest\SealNextBatchAction;
use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

beforeEach(function (): void {
    // Every change of the retention writes a new part for each one that other tests left.
    $this->emptyTables(
        'request_events', 'query_events', 'outgoing_request_events', 'exception_events', 'cache_events', 'log_events',
        'queued_job_events', 'job_attempt_events', 'command_events', 'scheduled_task_events', 'mail_events',
        'notification_events', 'user_details', 'event_rollups',
    );

    $this->keep = function (int $days): void {
        config(['laradar.retention_days' => $days]);
        app(ApplyRetentionAction::class)();
    };

    // ClickHouse drops expired parts in the background.
    $this->waitFor = function (array $expected, Closure $actual): void {
        $giveUpAt = microtime(true) + 60;

        while ($actual() !== $expected && microtime(true) < $giveUpAt) {
            usleep(100_000);
        }

        expect($actual())->toBe($expected);
    };
});

it('drops events beyond the retention, and moves the expiry of the others', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    try {
        ($this->keep)(90);
        // Each event is numbered by its age, so that it can be recognised.
        [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", array_map(
            fn (int $daysAgo): string => $record($daysAgo, $daysAgo),
            [0, 5, 20, 40, 80],
        ))));
        app(DrainSealedBatchAction::class)(app(SealNextBatchAction::class)(), isFirstAttempt: true);

        $kept = fn (): array => array_map(
            fn (string $sql): array => array_map(intval(...), array_column($this->clickHouseRows($sql), 'age')),
            [
                "SELECT toUInt32(trace_id) AS age FROM {$table} WHERE environment_uuid = '{$environmentUuid}' ORDER BY age",
                "SELECT dateDiff('day', toDate(bucket), today()) AS age FROM event_rollups WHERE environment_uuid = '{$environmentUuid}' AND source = '{$source}' ORDER BY age",
            ],
        );
        // How many days after its own day a part expires, in both tables.
        $lifetimes = fn (): array => array_map(intval(...), array_column($this->clickHouseRows(<<<SQL
            SELECT DISTINCT dateDiff('day', toDate(partition, 'UTC'), toDate(delete_ttl_info_max, 'UTC')) AS days
            FROM system.parts
            WHERE database = currentDatabase() AND table IN ('{$table}', 'event_rollups') AND active AND rows > 0
              AND toDate(partition) BETWEEN today() - 5 AND today()
            SQL), 'days'));

        expect($kept())->toBe([[0, 5, 20, 40, 80], [0, 5, 20, 40, 80]]);

        ($this->keep)(30);
        ($this->waitFor)([[0, 5, 20], [0, 5, 20]], $kept);
        ($this->waitFor)([31], $lifetimes);

        ($this->keep)(10);
        ($this->waitFor)([[0, 5], [0, 5]], $kept);

        ($this->keep)(60);
        ($this->waitFor)([61], $lifetimes);

        expect($kept())->toBe([[0, 5], [0, 5]])
            ->and($this->storedFigures([$environmentUuid], $table, $source, $hasDuration)['received'])->toBe(5);
    } finally {
        ($this->keep)(30);
    }
})->with('recorded events');

it('changes a table only when its retention differs, and never the receipts', function (): void {
    $definitions = fn (): array => array_column($this->clickHouseRows(<<<'SQL'
        SELECT name, extract(engine_full, 'TTL (.+) SETTINGS') AS ttl
        FROM system.tables
        WHERE database = currentDatabase()
          AND (name IN ('event_rollups', 'ingest_receipts', 'user_details') OR name LIKE '%\_events')
        SQL), 'ttl', 'name');
    $tables = [
        'request_events', 'query_events', 'outgoing_request_events', 'exception_events', 'cache_events', 'log_events',
        'queued_job_events', 'job_attempt_events', 'command_events', 'scheduled_task_events', 'mail_events',
        'notification_events', 'user_details', 'event_rollups',
    ];

    ($this->keep)(30);
    $logged = [];
    Log::listen(function ($message) use (&$logged): void {
        $logged[] = $message->context;
    });

    try {
        ($this->keep)(30);

        expect($logged)->toBe([]);

        ($this->keep)(31);

        expect($logged)->toBe(array_map(fn (string $table): array => ['table' => $table, 'days' => 31], $tables))
            ->and($definitions())->toEqual([
                ...array_fill_keys($tables, 'toDate(timestamp) + toIntervalDay(32)'),
                'event_rollups' => 'toDate(bucket) + toIntervalDay(32)',
                'ingest_receipts' => 'toDate(received_at) + toIntervalDay(91)',
            ]);
    } finally {
        ($this->keep)(30);
    }
});

it('covers every table that holds data of an environment', function (): void {
    $tables = array_column($this->clickHouseRows(<<<'SQL'
        SELECT DISTINCT table
        FROM system.columns
        WHERE database = currentDatabase() AND name = 'environment_uuid' AND table != 'ingest_receipts'
          AND table IN (SELECT name FROM system.tables WHERE database = currentDatabase() AND engine LIKE '%MergeTree')
        SQL), 'table');

    expect(array_keys((new ReflectionClassConstant(ApplyRetentionAction::class, 'TABLES'))->getValue()))
        ->toEqualCanonicalizing($tables);
});

it('forgets a user who was last seen before the retention', function (): void {
    $environmentUuid = (string) Str::uuid();
    $users = fn (): array => array_column($this->clickHouseRows(
        "SELECT user_id FROM user_details FINAL WHERE environment_uuid = '{$environmentUuid}' ORDER BY user_id",
    ), 'user_id');

    try {
        ($this->keep)(90);
        app(ClickHouse::class)->insert('user_details', array_map(fn (int $daysAgo): array => [
            'environment_uuid' => $environmentUuid,
            'user_id' => "seen {$daysAgo} days ago",
            'timestamp' => now()->subDays($daysAgo)->format('Y-m-d H:i:s.u'),
        ], [5, 40]), Str::uuid7().':user_details');

        expect($users())->toBe(['seen 40 days ago', 'seen 5 days ago']);

        ($this->keep)(30);

        ($this->waitFor)(['seen 5 days ago'], $users);
    } finally {
        ($this->keep)(30);
    }
});
