<?php

declare(strict_types=1);

use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\DrainSealedBatchAction;
use App\DTOs\Ingest\RepairPausesDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\Spool\RecordDecoder;
use App\Services\Spool\SetAsideFile;
use App\Services\Spool\Spool;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

beforeEach(function (): void {
    // Asking without a pause whether a deletion has ended uses up the ports of this machine: it took 3 seconds and 1,200 rounds.
    app()->instance(RepairPausesDto::class, new RepairPausesDto(betweenAnswers: 0, whileDeleting: [0.02]));

    $this->seal = fn (): string => app(Spool::class)->seal(app(Spool::class)->waiting());

    // As the drainer does with a directory that it finds.
    $this->drain = function (string $sealed): void {
        $drain = app(DrainSealedBatchAction::class);

        while ($drain($sealed) !== null) {
            usleep(20_000);
        }
    };

    $this->setAside = fn (string $environmentUuid, string $batchId): array => iterator_to_array(
        app(SetAsideFile::class)->entries($this->spoolPath("quarantine/records/{$environmentUuid}_{$batchId}.set-aside")),
    );

    $this->receipts = fn (string ...$environmentUuids): array => $this->clickHouseRows(
        "SELECT environment_uuid, batch_id, event_count, toUnixTimestamp64Milli(received_at) AS received_at
        FROM ingest_receipts WHERE environment_uuid IN ('".implode("', '", $environmentUuids)."') ORDER BY toString(batch_id)",
    );
});

it('stores a receipt for every batch, once', function (): void {
    $first = $this->acceptBatch(gzencode(requestRecord()."\n".requestRecord()));
    $second = $this->acceptBatch(gzencode(requestRecord()));
    $empty = $this->acceptBatch(gzencode("\n"), $first[0]);
    $sealed = ($this->seal)();
    File::copyDirectory($sealed, $this->spoolPath('copy'));
    // The receipts must not depend on when the batch is drained.
    $this->travel(2)->hours();

    ($this->drain)($sealed);

    $sealedAt = hexdec(substr(str_replace('-', '', basename($sealed)), 0, 12));
    $receipts = [
        ['environment_uuid' => $first[0], 'batch_id' => $first[1], 'event_count' => 2, 'received_at' => $sealedAt],
        ['environment_uuid' => $second[0], 'batch_id' => $second[1], 'event_count' => 1, 'received_at' => $sealedAt],
        ['environment_uuid' => $empty[0], 'batch_id' => $empty[1], 'event_count' => 0, 'received_at' => $sealedAt],
    ];

    expect(($this->receipts)($first[0], $second[0]))->toBe($receipts)
        ->and($this->spoolFiles('sealed'))->toBe([]);

    // As after a crash before the first marker.
    rename($this->spoolPath('copy'), $sealed);
    $this->travel(2)->hours();
    ($this->drain)($sealed);

    expect(($this->receipts)($first[0], $second[0]))->toBe($receipts)
        ->and($this->storedFigures([$first[0], $second[0]]))
        ->toMatchArray(['rows' => 3, 'summarised_rows' => 3, 'received' => 3, 'receipts' => 3]);
});

it('stores what ran each event, the attempt, the server and the frames', function (): void {
    [$environmentUuid] = $this->acceptBatch(recentBatch('chunk-all-types.ndjson', 'chunk-background.ndjson'));

    ($this->drain)(($this->seal)());

    $stored = fn (string $table, string $columns): array => array_map(array_values(...), $this->clickHouseRows(
        "SELECT {$columns} FROM {$table} WHERE environment_uuid = '{$environmentUuid}' ORDER BY timestamp",
    ));
    $caller = 'execution_type, execution_name';
    $request = ['request', 'POST /orders'];
    $job = ['job', 'App\Jobs\ChargeCustomer'];

    expect($stored('query_events', $caller))->toBe([$request])
        ->and($stored('cache_events', $caller))->toBe([$request])
        ->and($stored('queued_job_events', $caller))->toBe([$request])
        // The second of each does not say what ran it.
        ->and($stored('outgoing_request_events', $caller))->toBe([$request, ['', '']])
        ->and($stored('mail_events', $caller))->toBe([$job, ['', '']])
        ->and($stored('notification_events', $caller))->toBe([$job])
        ->and($stored('job_attempt_events', "attempt, server, {$caller}"))->toBe([
            [1, 'worker-1', ...$job], [2, 'worker-1', ...$job], [1, 'worker-1', 'job', 'App\Jobs\ImportCatalogue'],
        ])
        ->and(array_unique(array_column($stored('command_events', 'server'), 0)))->toBe(['worker-1'])
        ->and(array_unique(array_column($stored('scheduled_task_events', 'server'), 0)))->toBe(['worker-1'])
        ->and($stored('request_events', 'server'))->toBe([['web-1']]);

    $frames = [];

    foreach (explode("\n", formatFixture('chunk-all-types.ndjson').formatFixture('chunk-background.ndjson')) as $line) {
        $frames[] = json_decode($line, true)['frames'] ?? null;
    }

    expect(array_map(
        fn (array $row): array => [json_decode($row[0], true), ...array_slice($row, 1)],
        $stored('exception_events', "frames, {$caller}"),
    ))->toBe(array_map(null, array_values(array_filter($frames)), ['request', 'job'], ['POST /orders', 'App\Jobs\ImportCatalogue']));
});

it('stores a batch of every type', function (): void {
    $all = $this->acceptBatch(recentBatch('chunk-all-types.ndjson', 'chunk-background.ndjson'));
    $requests = $this->acceptBatch(recentBatch(), $all[0]);

    ($this->drain)(($this->seal)());

    expect($this->everythingStored($all[0]))->toBe([
        'rows' => [
            'cache_events' => 1, 'command_events' => 2, 'exception_events' => 2, 'job_attempt_events' => 3, 'log_events' => 3,
            'mail_events' => 2, 'notification_events' => 1, 'outgoing_request_events' => 2, 'query_events' => 1,
            'queued_job_events' => 1, 'request_events' => 5, 'scheduled_task_events' => 3, 'user_details' => 1,
        ],
        // The request and the exceptions of the signed-in user are in "user" as well, and "job" has the queued job beside
        // its attempts.
        'summarised' => [
            'cache_event' => 1, 'command' => 2, 'exception' => 2, 'job' => 4, 'log' => 3, 'mail' => 2, 'notification' => 1,
            'outgoing_request' => 2, 'query' => 1, 'request' => 5, 'scheduled_task' => 3, 'user' => 3,
        ],
        'received' => 27,
        'receipts' => 2,
    ])
        ->and(array_column(($this->receipts)($all[0]), 'event_count', 'batch_id'))->toEqual([$all[1] => 23, $requests[1] => 4])
        ->and($this->spoolFiles('quarantine/records'))->toBe([])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('writes no marker for a table without rows', function (): void {
    $lines = explode("\n", trim(gzdecode(recentBatch('chunk-all-types.ndjson'))));
    $this->acceptBatch(gzencode(implode("\n", preg_grep('/"type":"(log|query)"/', $lines))));
    $sealed = ($this->seal)();
    $clickHouse = app(ClickHouse::class);
    $clickHouse->statement('RENAME TABLE ingest_receipts TO ingest_receipts_away');

    try {
        expect(fn () => ($this->drain)($sealed))->toThrow(ClickHouseException::class, 'UNKNOWN_TABLE');
    } finally {
        $clickHouse->statement('RENAME TABLE ingest_receipts_away TO ingest_receipts');
    }

    expect(array_values(preg_grep('/\.stored$/', $this->spoolFiles('sealed/*'))))->toBe(['log_events.stored', 'query_events.stored']);
});

it('removes an empty sealed directory without asking ClickHouse', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);
    app(Spool::class)->nextSealed();
    mkdir($sealed = $this->spoolPath('sealed/'.Str::uuid7()));

    ($this->drain)($sealed);

    expect($this->spoolFiles('*'))->toBe([]);
});

it('only deletes what is left once the receipts are stored', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord()));
    $sealed = ($this->seal)();
    app(Spool::class)->markStored($sealed, 'ingest_receipts');

    ($this->drain)($sealed);

    expect($this->storedFigures([$environmentUuid])['rows'])->toBe(0)
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('keeps a batch whose receipts cannot be stored, and stores it once afterwards', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])."\n".requestRecord(['duration' => 5])));
    $sealed = ($this->seal)();
    $clickHouse = app(ClickHouse::class);
    $clickHouse->statement('RENAME TABLE ingest_receipts TO ingest_receipts_away');

    try {
        expect(fn () => ($this->drain)($sealed))->toThrow(ClickHouseException::class, 'UNKNOWN_TABLE');
    } finally {
        $clickHouse->statement('RENAME TABLE ingest_receipts_away TO ingest_receipts');
    }

    expect($this->spoolFiles('sealed'))->toBe([basename($sealed)])
        ->and($this->spoolFiles('sealed/*'))->toHaveCount(2)->toContain('request_events.stored')
        ->and($this->spoolFiles('quarantine'))->toBe([]);

    ($this->drain)($sealed);

    expect($this->storedFigures([$environmentUuid]))->toBe([
        'rows' => 2, 'duration' => 12, 'summarised_rows' => 2, 'summarised_duration' => 12, 'received' => 2, 'receipts' => 1,
    ])->and($this->spoolFiles('*'))->toBe([]);
});

it('sets unreadable records aside with their line, reason and exact bytes, and stores the others', function (): void {
    $this->freezeTime();
    $unknown = requestRecord(['v' => 2, 'new' => 'value']);
    $batch = $this->acceptBatch(gzencode(implode("\n", [
        requestRecord(), "{\"broken\": \"\xff\x00", '', $unknown, requestRecord(['status' => 'x']), requestRecord(),
    ])));

    ($this->drain)(($this->seal)());

    expect($this->storedFigures([$batch[0]]))
        ->toMatchArray(['rows' => 2, 'summarised_rows' => 2, 'received' => 2, 'receipts' => 1])
        ->and(($this->setAside)(...$batch))->toBe([
            ['line' => 2, 'reason' => 'The line is not a JSON object.', 'data' => "{\"broken\": \"\xff\x00"],
            ['line' => 4, 'reason' => 'The record has an unknown version or type.', 'data' => $unknown],
            ['line' => 5, 'reason' => "The record's status is missing or not a number.", 'data' => requestRecord(['status' => 'x'])],
        ])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('sets a batch that cannot be read aside whole, and stores the others', function (Closure $content, string $reason): void {
    $content = $content();
    $good = $this->acceptBatch(recentBatch());
    $bad = $this->acceptBatch($content);
    $last = $this->acceptBatch(recentBatch());

    ($this->drain)(($this->seal)());

    [$entry] = $entries = ($this->setAside)(...$bad);

    expect($entries)->toHaveCount(1)
        ->and($entry['line'])->toBe(0)
        ->and($entry['reason'])->toContain($reason)
        ->and($entry['data'] === $content)->toBeTrue()
        ->and($this->storedFigures([$bad[0]]))->toMatchArray(['rows' => 0, 'received' => 0, 'receipts' => 1])
        ->and($this->storedFigures([$good[0], $last[0]]))
        ->toMatchArray(['rows' => 8, 'summarised_rows' => 8, 'received' => 8, 'receipts' => 2])
        ->and($this->spoolFiles('quarantine/records'))->toHaveCount(1)
        ->and($this->spoolFiles('*'))->toBe([]);
})->with([
    // Its first records are readable, and one of them is unreadable by itself.
    'damaged at the end' => [
        fn (): string => substr(gzencode("{}\n".implode("\n", array_map(fn (): string => requestRecord(), range(1, 500)))), 0, -4),
        'damaged',
    ],
    'over the ceiling' => [fn (): string => gzencode(requestRecord()."\n".str_repeat("\0", 16 * 1024 * 1024)), 'over 16 MB'],
    'too many lines' => [fn (): string => gzencode(requestRecord().str_repeat("\n", 100_001)), 'more than 100,000 lines'],
    'too much of it unreadable' => [fn (): string => gzencode(requestRecord().str_repeat("\nx", 99_999)), 'Too much of the batch is unreadable'],
    'all of a newer beacon' => [
        fn (): string => gzencode(implode("\n", array_map(fn (int $number): string => eventRecord('query', ['v' => 2, 'duration' => $number]), range(1, 4_000)))),
        'Too much of the batch is unreadable',
    ],
]);

it('sets records aside one by one up to 1 MB, or four times the batch', function (Closure $content, int $expectedEntries): void {
    $content = $content();
    $batch = $this->acceptBatch($content);
    $sealed = ($this->seal)();

    ($this->drain)($sealed);

    $size = filesize($this->spoolPath('quarantine/records/'.implode('_', $batch).'.set-aside'));

    expect(($this->setAside)(...$batch))->toHaveCount($expectedEntries)
        ->and($size)->toBeLessThanOrEqual(max(1_048_576, 4 * strlen($content)));
})->with([
    // Each of these entries takes 71 bytes, because its line has five digits.
    'just under 1 MB' => [fn (): string => gzencode(str_repeat("\n", 9_999).str_repeat("x\n", 14_768)), 14_768],
    'just over 1 MB' => [fn (): string => gzencode(str_repeat("\n", 9_999).str_repeat("x\n", 14_769)), 1],
    // Hardly compressible, so the entries take about 2.7 times the batch.
    'over 1 MB, but not over four times the batch' => [
        fn (): string => gzencode(implode("\n", array_map(fn (): string => bin2hex(random_bytes(50_000)), range(1, 20)))), 20,
    ],
]);

it('keeps the earlier decision about single records, however much they take', function (bool $isMarked): void {
    $record = requestRecord(['duration' => 7]);
    $content = gzencode($record.str_repeat("\nx", 20_000));
    $batch = $this->acceptBatch($content);
    $sealed = ($this->seal)();
    [$source] = app(Spool::class)->sources($sealed);
    $entries = array_map(
        fn (int $line): array => ['line' => $line, 'reason' => 'The line is not a JSON object.', 'data' => 'x'],
        range(2, 20_001),
    );
    // As an older release left it.
    app(Spool::class)->decide($source, $entries);

    if ($isMarked) {
        $row = app(RecordDecoder::class)->decode($record, $batch[0], (int) now()->getPreciseTimestamp(6))->toRow();
        // With another token, the row would be stored twice if the marker were ignored.
        app(ClickHouse::class)->insert('request_events', [$row], Str::uuid7().':request_events');
        app(Spool::class)->markStored($sealed, 'request_events');
    }

    ($this->drain)($sealed);

    $figures = ['rows' => 1, 'duration' => 7, 'summarised_rows' => 1, 'summarised_duration' => 7, 'received' => 1, 'receipts' => 1];
    expect($this->storedFigures([$batch[0]]))->toBe($figures)
        ->and(($this->setAside)(...$batch) === $entries)->toBeTrue();

    $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
    $this->artisan('laradar:drain --once')->assertSuccessful();

    // The replay has a receipt of its own.
    expect($this->storedFigures([$batch[0]]))->toBe([...$figures, 'receipts' => 2])
        ->and(($this->setAside)(...$batch) === $entries)->toBeTrue()
        ->and($this->spoolFiles('*'))->toBe([]);
})->with(['before the insert' => [false], 'after the marker' => [true]]);

it('sets a batch with too much unreadable aside whole again when it is replayed, unchanged', function (): void {
    $content = gzencode(requestRecord().str_repeat("\nx", 99_999));
    $batch = $this->acceptBatch($content);
    $path = $this->spoolPath('quarantine/records/'.implode('_', $batch).'.set-aside');

    $this->artisan('laradar:drain --once')->assertSuccessful();
    $first = file_get_contents($path);

    foreach ([1, 2] as $replay) {
        $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
        $this->artisan('laradar:drain --once')->assertSuccessful();

        expect(file_get_contents($path) === $first)->toBeTrue()
            ->and($this->storedFigures([$batch[0]]))->toMatchArray(['rows' => 0, 'received' => 0])
            ->and($this->spoolFiles('*'))->toBe([]);
    }

    expect(strlen($first))->toBeLessThan(2 * strlen($content) + 200);
});

it('stores a batch of a newer beacon that waited whole, once this release can read it', function (): void {
    // What the release before it made of these records, which it did not know.
    $content = gzencode(implode("\n", [
        ...array_map(fn (int $number): string => eventRecord('query', ['duration' => $number]), range(1, 4_000)), 'broken', requestRecord(),
    ]));
    $batch = $this->acceptBatch($content);
    $sealed = ($this->seal)();
    [$source] = app(Spool::class)->sources($sealed);
    app(Spool::class)->decide($source, [[
        'line' => SetAsideFile::WHOLE_BATCH, 'reason' => 'Too much of the batch is unreadable to set its records aside one by one.', 'data' => $content,
    ]]);

    ($this->drain)($sealed);

    expect($this->everythingStored($batch[0]))->toBe(['rows' => [], 'summarised' => [], 'received' => 0, 'receipts' => 1]);

    $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->everythingStored($batch[0]))->toBe([
        'rows' => ['query_events' => 4_000, 'request_events' => 1], 'summarised' => ['query' => 4_000, 'request' => 1],
        'received' => 4_001, 'receipts' => 2,
    ])
        ->and(($this->setAside)(...$batch))->toBe([['line' => 4_001, 'reason' => 'The line is not a JSON object.', 'data' => 'broken']])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('sets aside any number of damaged batches', function (int $count): void {
    $batches = array_map(fn (): array => $this->acceptBatch('damaged'), range(1, $count));

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures(array_column($batches, 0)))->toMatchArray(['rows' => 0, 'received' => 0, 'receipts' => $count])
        ->and($this->spoolFiles('quarantine/records'))->toHaveCount($count)
        ->and($this->spoolFiles('*'))->toBe([]);
})->with([1, 11]);

it('sets a line of 16 MB aside within 128 MB of memory', function (): void {
    // Random, so that it is read in many pieces, but of eight letters only, to fit the body limit.
    $line = strtr(bin2hex(random_bytes(8 * 1024 * 1024)), '89abcdef', '01234567');
    $batch = $this->acceptBatch(gzencode($line));

    $result = Process::path(base_path())->env([
        'CLICKHOUSE_DATABASE' => config('laradar.clickhouse.database'),
        'LARADAR_SPOOL_PATH' => $this->spoolPath(),
        'LARADAR_SPOOL_MIN_FREE_BYTES' => '0',
    ])->run([PHP_BINARY, '-d', 'memory_limit=128M', '-d', 'auto_prepend_file='.base_path('tests/free-disk.php'), 'artisan', 'laradar:drain', '--once']);

    [$entry] = ($this->setAside)(...$batch);

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput())
        ->and($entry['line'])->toBe(1)
        ->and($entry['reason'])->toBe('The line is over 256 KB.')
        ->and($entry['data'] === $line)->toBeTrue()
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('reads records that were set aside earlier, and keeps those that still cannot be read', function (): void {
    $environmentUuid = (string) Str::uuid();
    $batchIds = [(string) Str::uuid7(), (string) Str::uuid7(), (string) Str::uuid7()];
    app(Spool::class)->nextSealed();
    mkdir($sealed = $this->spoolPath('sealed/'.Str::uuid7()));

    foreach ([
        [['line' => 3, 'reason' => 'Old.', 'data' => requestRecord()], ['line' => 9, 'reason' => 'Old.', 'data' => 'broken']],
        [['line' => 0, 'reason' => 'Old.', 'data' => recentBatch()]],
        [['line' => 0, 'reason' => 'Old.', 'data' => 'damaged']],
    ] as $index => $entries) {
        $file = fopen("{$sealed}/{$environmentUuid}_{$batchIds[$index]}.replay", 'wb');

        foreach ($entries as $entry) {
            app(SetAsideFile::class)->append($file, ...$entry);
        }

        fclose($file);
    }

    ($this->drain)($sealed);

    expect($this->storedFigures([$environmentUuid]))
        ->toMatchArray(['rows' => 5, 'summarised_rows' => 5, 'received' => 5, 'receipts' => 3])
        ->and(($this->setAside)($environmentUuid, $batchIds[0]))
        ->toBe([['line' => 9, 'reason' => 'The line is not a JSON object.', 'data' => 'broken']])
        ->and(($this->setAside)($environmentUuid, $batchIds[2]))->toBe([['line' => 0, 'reason' => 'Old.', 'data' => 'damaged']])
        ->and($this->spoolFiles('quarantine/records'))->toHaveCount(2)
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('judges the age of events by when they were sealed, however late they are drained', function (): void {
    $keep = function (int $days): void {
        config(['laradar.retention_days' => $days]);
        app(ApplyRetentionAction::class)();
    };
    // Or ClickHouse would delete the old event.
    $keep(90);

    try {
        $batch = $this->acceptBatch(gzencode(implode("\n", [
            requestRecord(['timestamp' => (int) now()->subDays(89)->getPreciseTimestamp(6), 'duration' => 7]),
            requestRecord(['timestamp' => (int) now()->addDays(2)->getPreciseTimestamp(6), 'duration' => 5]),
        ])));
        $sealed = ($this->seal)();
        // By now the first event is too old, and the second is no longer in the future.
        $this->travel(2)->days();

        ($this->drain)($sealed);

        expect($this->storedFigures([$batch[0]]))->toMatchArray(['rows' => 1, 'duration' => 7])
            ->and(array_column(($this->setAside)(...$batch), 'line'))->toBe([2])
            ->and($this->spoolFiles('quarantine/records'))->toHaveCount(1);
    } finally {
        $keep(30);
    }
});

it('stops when a record that was readable no longer is', function (): void {
    $this->acceptBatch(gzencode("broken\n".requestRecord()."\nbroken too"));
    $sealed = ($this->seal)();
    [$source] = app(Spool::class)->sources($sealed);
    app(Spool::class)->decide($source, [['line' => 1, 'reason' => 'Old.', 'data' => 'broken']]);

    expect(fn () => ($this->drain)($sealed))->toThrow(function (RuntimeException $exception): void {
        expect($exception::class)->toBe(RuntimeException::class)
            ->and($exception->getMessage())->toContain('cannot be read any more')->not->toContain('broken');
    })->and($this->spoolFiles('sealed/*'))->toHaveCount(2);
});
