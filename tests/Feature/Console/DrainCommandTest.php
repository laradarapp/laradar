<?php

declare(strict_types=1);

use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\DrainSealedBatchAction;
use App\Actions\Ingest\FindMissingTablesAction;
use App\Actions\Ingest\RepairBatchAction;
use App\Actions\Ingest\SealNextBatchAction;
use App\DTOs\Ingest\RepairPausesDto;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\Spool\InsufficientSpaceException;
use App\Services\Spool\SetAsideFile;
use App\Services\Spool\Spool;
use Illuminate\Console\Signals;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    $this->accept = fn (?string $content = null): string => $this->acceptBatch($content ?? recentBatch())[0];

    $this->record = fn (string $path, array $changes = []): string => requestRecord(['path' => $path, ...$changes]);

    $this->storedPaths = fn (string $environmentUuid): array => array_column($this->clickHouseRows(
        "SELECT path FROM request_events WHERE environment_uuid = '{$environmentUuid}' ORDER BY path",
    ), 'path');

    $this->bringBack = fn (ClickHouse $clickHouse, int $port) => (new ReflectionProperty(ClickHouse::class, 'client'))
        ->getValue($clickHouse)->transport()->setHost(config('laradar.clickhouse.host'), $port);

    $this->pointTo = fn (ClickHouse $clickHouse, string $database) => (new ReflectionProperty(ClickHouse::class, 'client'))
        ->getValue($clickHouse)->database($database);

    // Gives another server or database to the step that stores rows, and to nothing else.
    $this->drainWith = fn (?string $host, string $database = '') => app()->when([DrainSealedBatchAction::class, RepairBatchAction::class])
        ->needs(ClickHouse::class)
        ->give(fn (): ClickHouse => $host === null ? app(ClickHouse::class) : new ClickHouse(
            $host, config('laradar.clickhouse.port'), $database, 'default', '',
        ));

    // As the watcher does, which deletes its only copy on this answer.
    $this->post = function (Environment $environment): void {
        $content = recentBatch();
        $this->call('POST', '/api/v1/ingest', server: $this->transformHeadersToServerVars([
            'Authorization' => "Bearer {$environment->token}",
            'Laradar-Batch-Id' => (string) Str::uuid7(),
            'Laradar-Content-SHA256' => hash('sha256', $content),
        ]), content: $content)->assertStatus(202);
    };

    $this->keep = function (int $days): void {
        config(['laradar.retention_days' => $days]);
        app(ApplyRetentionAction::class)();
    };
    // So that no drainer in these tests changes it, unless the test is about that.
    ($this->keep)(30);

    $this->logged = [];
    Log::listen(function ($message): void {
        $this->logged[] = $message;
    });
});

it('stores the batches of two environments through one insert', function (): void {
    $first = ($this->accept)();
    $second = ($this->accept)();

    $this->artisan('laradar:drain --once')->assertSuccessful();

    $rows = $this->clickHouseRows(<<<SQL
        SELECT environment_uuid, count() AS rows, groupUniqArray(_part) AS parts, groupUniqArray(_partition_id) AS days
        FROM request_events WHERE environment_uuid IN ('{$first}', '{$second}') GROUP BY environment_uuid
        SQL);

    expect(array_column($rows, 'rows', 'environment_uuid'))->toEqualCanonicalizing([$first => 4, $second => 4])
        // One insert writes one part per day.
        ->and(array_unique(array_merge(...array_column($rows, 'parts'))))
        ->toHaveCount(count(array_unique(array_merge(...array_column($rows, 'days')))))
        ->and($this->spoolFiles('*'))->toBe([])
        ->and($this->logged)->toBe([]);
});

it('stores the records around an empty line', function (): void {
    $environmentUuid = ($this->accept)(gzencode(($this->record)('/a')."\n\n".($this->record)('/b')."\n"));

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect(($this->storedPaths)($environmentUuid))->toBe(['/a', '/b'])
        ->and($this->logged)->toBe([]);
});

it('stores records whose values do not fit their columns, together with the rest', function (): void {
    $environmentUuid = ($this->accept)(gzencode(implode("\n", [
        ($this->record)('/a'),
        ($this->record)('/b', ['status' => 70_000, 'duration' => -1]),
        ($this->record)('/c', ['status' => '404', 'duration' => 1e30]),
        ($this->record)('/skipped', ['timestamp' => -500_000]),
        ($this->record)('/set aside', ['timestamp' => PHP_INT_MAX]),
    ])));

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->clickHouseRows(<<<SQL
        SELECT path, status, toString(duration) AS duration
        FROM request_events WHERE environment_uuid = '{$environmentUuid}' AND path != '/a' ORDER BY path
        SQL))->toBe([
        ['path' => '/b', 'status' => 65_535, 'duration' => '0'],
        ['path' => '/c', 'status' => 404, 'duration' => (string) PHP_INT_MAX],
    ])
        ->and(($this->storedPaths)($environmentUuid))->toBe(['/a', '/b', '/c'])
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0]->level)->toBe('warning')
        ->and($this->logged[0]->context)->toMatchArray(['set_aside' => 1, 'too_old' => 1])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('waits for ClickHouse at its start, then applies the retention once and drains', function (): void {
    $environmentUuid = ($this->accept)();
    ($this->keep)(31);
    config(['laradar.retention_days' => 30]);
    $this->logged = [];

    $port = config('laradar.clickhouse.port');
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    $waits = [];
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function ($duration) use (&$waits, $port): void {
        $waits[] = [(int) $duration->totalSeconds, $this->spoolFiles('incoming') === []];

        if (count($waits) === 2) {
            ($this->bringBack)(app(ClickHouse::class), $port);
        }
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    config(['laradar.clickhouse.port' => $port]);

    expect(array_slice($waits, 0, 3))->toBe([[5, false], [5, false], [1, true]])
        ->and(array_map(fn ($message): array => [$message->level, $message->context['table'] ?? null, $message->context['days'] ?? null], $this->logged))
        ->toBe([['error', null, null], ['error', null, null], ...array_map(fn (string $table): array => ['info', $table, 30], [
            'request_events', 'query_events', 'outgoing_request_events', 'exception_events', 'cache_events', 'log_events',
            'queued_job_events', 'job_attempt_events', 'command_events', 'scheduled_task_events', 'mail_events',
            'notification_events', 'user_details', 'event_rollups',
        ])])
        ->and($this->storedFigures([$environmentUuid]))
        ->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1]);
});

it('stores nothing until every table and view exists', function (string $missing): void {
    $environmentUuid = ($this->accept)();
    $database = config('laradar.clickhouse.database');
    // For this step alone.
    $incomplete = $this->incompleteClickHouse($missing);
    app()->when(FindMissingTablesAction::class)->needs(ClickHouse::class)->give(fn (): ClickHouse => $incomplete);

    $waits = [];
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function ($duration) use (&$waits, $incomplete, $database, $environmentUuid): void {
        // The rest of the hour shows nothing more, and each look is four queries.
        if (count($waits) === 3) {
            return;
        }

        $waits[] = [(int) $duration->totalSeconds, $this->storedFigures([$environmentUuid])['rows']];

        if (count($waits) === 2) {
            ($this->pointTo)($incomplete, $database);
        }
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    expect($waits)->toBe([[5, 0], [5, 0], [1, 4]])
        ->and(array_map(fn ($message): array => [$message->level, $message->context], $this->logged))
        ->toBe([['error', ['missing' => [$missing]]], ['error', ['missing' => [$missing]]]])
        ->and($this->logged[0]->message)->toStartWith('ClickHouse lacks tables or views of Laradar.')
        ->and($this->storedFigures([$environmentUuid]))
        ->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1]);
})->with('what ClickHouse may lack');

it('notices within a minute that a view is gone while it runs, and stores nothing more until it is back', function (): void {
    $this->freezeTime();
    $startedAt = now();
    $first = ($this->accept)();
    $second = null;
    $database = config('laradar.clickhouse.database');
    // For the question alone. It is complete when the drainer starts.
    $asked = $this->incompleteClickHouse('mail_events_rollup');
    ($this->pointTo)($asked, $database);
    app()->when(FindMissingTablesAction::class)->needs(ClickHouse::class)->give(fn (): ClickHouse => $asked);

    $pauses = 0;
    $noticedAfter = null;
    $whileMissing = [];
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function ($duration) use (&$pauses, &$noticedAfter, &$whileMissing, &$second, $asked, $database, $startedAt): void {
        if (++$pauses === 1) {
            ($this->pointTo)($asked, "{$database}_incomplete");
        }

        if ((int) $duration->totalSeconds !== 5) {
            return;
        }

        // Sleep has moved the clock already.
        $noticedAfter ??= (int) $startedAt->diffInSeconds(now()) - 5;
        $second ??= ($this->accept)();
        $whileMissing[] = [count($this->spoolFiles('incoming')), $this->storedFigures([$second])['rows']];

        if (count($whileMissing) === 3) {
            ($this->pointTo)($asked, $database);
        }
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    // Any sooner, and it would ask more often than once a minute.
    expect($noticedAfter)->toBe(60)
        ->and($whileMissing)->toBe([[1, 0], [1, 0], [1, 0]])
        ->and(array_column($this->logged, 'context'))->toBe(array_fill(0, 3, ['missing' => ['mail_events_rollup']]));

    foreach ([$first, $second] as $environmentUuid) {
        expect($this->storedFigures([$environmentUuid]))
            ->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1]);
    }
});

it('names a table of events that is lost while it runs, and then finishes the sealed batch before the next', function (): void {
    $database = config('laradar.clickhouse.database');
    $lossy = $this->incompleteClickHouse('request_events');
    ($this->pointTo)($lossy, $database);

    foreach ([FindMissingTablesAction::class, DrainSealedBatchAction::class, RepairBatchAction::class] as $step) {
        app()->when($step)->needs(ClickHouse::class)->give(fn (): ClickHouse => $lossy);
    }

    $pauses = 0;
    $environmentUuids = [];
    $directories = [];
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function () use (&$pauses, &$environmentUuids, &$directories, $lossy, $database): void {
        if (++$pauses === 1) {
            ($this->pointTo)($lossy, "{$database}_incomplete");
            $environmentUuids[] = ($this->accept)();
        }

        if ($pauses === 2) {
            // Its failed batch is sealed, and this one comes after it.
            $environmentUuids[] = ($this->accept)();
        }

        if (array_key_exists('missing', end($this->logged)?->context ?? [])) {
            $directories[] = [count($this->spoolFiles('sealed')), count($this->spoolFiles('incoming'))];

            if (count($directories) === 2) {
                ($this->pointTo)($lossy, $database);
            }
        }
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    $contexts = array_column($this->logged, 'context');
    $named = array_values(array_filter($contexts, fn (array $context): bool => isset($context['missing'])));
    $failed = array_slice($contexts, 0, -count($named));

    // At first every attempt fails, for no longer than a minute.
    expect(array_unique(array_column($failed, 'code')))->toBe([60])
        ->and(count($failed))->toBeLessThanOrEqual(12)
        ->and(array_unique(array_column($failed, 'drain_batch')))->toHaveCount(1)
        ->and($named)->toBe(array_fill(0, 2, ['missing' => ['request_events']]))
        ->and(array_slice($directories, 0, 2))->toBe([[1, 1], [1, 1]])
        ->and($this->spoolFiles('*'))->toBe([]);

    foreach ($environmentUuids as $environmentUuid) {
        expect($this->storedFigures([$environmentUuid]))
            ->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1]);
    }
});

it('requires every table and view that the migrations create', function (): void {
    // Without what other tests make.
    $created = array_column($this->clickHouseRows(<<<'SQL'
        SELECT name FROM system.tables
        WHERE database = currentDatabase() AND NOT startsWith(name, 'clickhouse_service_test') AND name != 'refusing_test_view'
        SQL), 'name');
    // This database has none of them, so all that is asked for is missing.
    $empty = new ClickHouse(config('laradar.clickhouse.host'), config('laradar.clickhouse.port'), 'default', 'default', '');

    expect((new FindMissingTablesAction($empty))())->toEqualCanonicalizing($created)
        // The banner tells them from the tables by this.
        ->and(array_values(preg_grep('/_rollup$/', $created)))->toEqualCanonicalizing(FindMissingTablesAction::VIEWS);
});

it('stores a backlog of 90 days, skips older events, and stores it only once when it is drained again', function (): void {
    // With the default, ClickHouse would drop the older ones.
    ($this->keep)(90);
    $this->logged = [];
    // The deletion from so many days takes seconds. Asking without a pause whether it has ended uses up the ports of this machine.
    app()->instance(RepairPausesDto::class, new RepairPausesDto(betweenAnswers: 0, whileDeleting: [0.02]));

    try {
        // A minute of leeway for the time until the batch is sealed.
        $environmentUuid = ($this->accept)(gzencode(implode("\n", array_map(
            fn (int $day): string => ($this->record)("/{$day}", [
                'timestamp' => (int) now()->subDays($day)->addMinute()->getPreciseTimestamp(6),
            ]),
            range(1, 91),
        ))));
        $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());
        File::copyDirectory($sealed, $this->spoolPath('copy'));

        $this->artisan('laradar:drain --once')->assertSuccessful();

        expect(($this->storedPaths)($environmentUuid))->toHaveCount(90)->not->toContain('/91')
            ->and($this->logged)->toHaveCount(1)
            ->and($this->logged[0]->context)->toBe(['drain_batch' => basename($sealed), 'set_aside' => 0, 'too_old' => 1])
            ->and($this->spoolFiles('sealed'))->toBe([]);

        // As after a crash between the insert and the deletion.
        rename($this->spoolPath('copy'), $sealed);
        $this->artisan('laradar:drain --once')->assertSuccessful();

        expect($this->storedFigures([$environmentUuid]))
            ->toMatchArray(['rows' => 90, 'summarised_rows' => 90, 'received' => 90, 'receipts' => 1])
            ->and($this->spoolFiles('*'))->toBe([]);
    } finally {
        // Or each of these days gets another part.
        $this->emptyTables('request_events', 'event_rollups');
        ($this->keep)(30);
    }
});

it('deletes a batch that holds no records at all', function (): void {
    ($this->accept)(gzencode("\n"));

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->spoolFiles('*'))->toBe([]);
});

it('drains a directory of ten batches, as an older version sealed it, and then the rest', function (): void {
    $environmentUuids = array_map(fn (): string => ($this->accept)(), range(1, 12));

    $sealed = app(Spool::class)->seal(array_slice(app(Spool::class)->waiting(), 0, 10));

    expect(array_map(fn (string $file): string => strstr(basename($file), '_', true), app(Spool::class)->sources($sealed)))
        ->toEqualCanonicalizing(array_slice($environmentUuids, 0, 10));

    $this->artisan('laradar:drain --once')->assertSuccessful();

    foreach ($environmentUuids as $environmentUuid) {
        expect($this->storedFigures([$environmentUuid]))
            ->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1]);
    }

    expect($this->spoolFiles('*'))->toBe([]);
});

it('returns files that an interrupted run left in sealing to incoming, and stores them once', function (): void {
    [$left, $batchId] = $this->acceptBatch(recentBatch());
    $name = $this->spoolFiles('incoming')[0];
    rename($this->spoolPath("incoming/{$name}"), $this->spoolPath("sealing/{$name}"));
    // Its resend arrived in the meantime.
    $this->acceptBatch(recentBatch(), $left, $batchId);
    $new = ($this->accept)();

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$left]))->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1])
        ->and($this->storedFigures([$new]))->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('refuses to run beside another drainer', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $environmentUuid = ($this->accept)();
    $lock = app(Spool::class)->lock();

    $this->artisan('laradar:drain')
        ->expectsOutputToContain('Another drainer is already running on this spool.')
        ->assertFailed();

    expect($this->spoolFiles('incoming'))->toHaveCount(1);

    fclose($lock);
    $this->artisan('laradar:drain --once')->assertSuccessful();
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect(($this->storedPaths)($environmentUuid))->toHaveCount(4);
});

it('stops when it cannot write a marker, and stores the batch once after the next start', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $environmentUuid = ($this->accept)();
    $sealed = app(SealNextBatchAction::class)();
    chmod($sealed, 0500);

    try {
        $this->artisan('laradar:drain')->assertFailed();
    } finally {
        chmod($sealed, 0770);
    }

    expect($this->storedFigures([$environmentUuid]))->toMatchArray(['rows' => 4, 'receipts' => 0])
        ->and($this->spoolFiles('sealed'))->toBe([basename($sealed)])
        ->and($this->spoolFiles('sealed/*'))->toHaveCount(1)
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0]->context['drain_batch'])->toBe(basename($sealed))
        ->and($this->logged[0]->context['message'])->toContain('request_events.stored');
    Sleep::assertNeverSlept();

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$environmentUuid]))
        ->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('does not store a batch again that is resent', function (Closure $beforeResend): void {
    $content = recentBatch();
    [$environmentUuid, $batchId] = $this->acceptBatch($content);
    $beforeResend->call($this);
    $this->acceptBatch($content, $environmentUuid, $batchId);

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$environmentUuid]))->toBe([
        'rows' => 4, 'duration' => 194560, 'summarised_rows' => 4, 'summarised_duration' => 194560, 'received' => 4, 'receipts' => 1,
    ])->and($this->spoolFiles('*'))->toBe([]);
})->with([
    'after it was stored' => fn () => $this->artisan('laradar:drain --once')->assertSuccessful(),
    'while its first copy is sealed' => fn () => app(SealNextBatchAction::class)(),
]);

it('confirms batches while ClickHouse is down, and stores each once afterwards', function (): void {
    $port = config('laradar.clickhouse.port');
    $environment = Environment::factory()->create();
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->post)($environment);
    $this->artisan('laradar:drain --once')->assertFailed();
    ($this->post)($environment);
    $this->artisan('laradar:drain --once')->assertFailed();

    expect($this->spoolFiles('incoming'))->toHaveCount(2);

    config(['laradar.clickhouse.port' => $port]);
    app()->forgetInstance(ClickHouse::class);
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$environment->uuid]))
        ->toMatchArray(['rows' => 8, 'summarised_rows' => 8, 'received' => 8, 'receipts' => 2])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('accepts batches while ClickHouse lacks a table, and stores each once afterwards', function (): void {
    $environment = Environment::factory()->create();
    $incomplete = $this->incompleteClickHouse('query_events');
    $complete = app(ClickHouse::class);
    app()->instance(ClickHouse::class, $incomplete);

    ($this->post)($environment);
    $this->artisan('laradar:drain --once')->assertFailed();
    ($this->post)($environment);

    expect($this->spoolFiles('incoming'))->toHaveCount(2)
        ->and(array_column($this->logged, 'context'))->toBe([['missing' => ['query_events']]])
        // It can wait, unlike a page.
        ->and(clickHouseTimeout($incomplete))->toBe(120);

    app()->instance(ClickHouse::class, $complete);
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$environment->uuid]))
        ->toMatchArray(['rows' => 8, 'summarised_rows' => 8, 'received' => 8, 'receipts' => 2])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('works through a backlog without pausing', function (): void {
    foreach (range(1, 23) as $batch) {
        ($this->accept)();
    }

    $waiting = [];
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function () use (&$waiting): void {
        $waiting[] = count($this->spoolFiles('incoming'));
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    expect(array_slice($waiting, 0, 3))->toBe([3, 0, 0]);
});

it('keeps a batch unchanged while ClickHouse fails for any other reason than its data', function (int $code, Closure $break, Closure $repair): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(($this->record)('/marker')));
    $sealed = basename(app(SealNextBatchAction::class)());
    $break->call($this);

    try {
        $this->artisan('laradar:drain --once')->assertFailed();
        $files = $this->spoolFiles('sealed/*');
        $this->artisan('laradar:drain --once')->assertFailed();
    } finally {
        $repair->call($this);
    }

    expect($this->spoolFiles('sealed'))->toBe([$sealed])
        ->and($this->spoolFiles('sealed/*'))->toBe($files)
        ->and($this->spoolFiles('quarantine'))->toBe([])
        ->and(array_map(fn ($message): array => [$message->context['drain_batch'], $message->context['code']], $this->logged))
        ->toBe([[$sealed, $code], [$sealed, $code]])
        ->and(json_encode($this->logged))->not->toContain('marker');

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$environmentUuid]))
        ->toMatchArray(['rows' => 1, 'summarised_rows' => 1, 'received' => 1, 'receipts' => 1])
        ->and($this->spoolFiles('*'))->toBe([]);
})->with([
    'unknown database' => [
        81,
        fn () => ($this->drainWith)(config('laradar.clickhouse.host'), 'laradar_test_missing'),
        fn () => ($this->drainWith)(null),
    ],
    // Curl's code for this is the same number as one of the errors that quarantine.
    'unknown host' => [6, fn () => ($this->drainWith)('laradar.invalid', 'laradar_test'), fn () => ($this->drainWith)(null)],
    'missing table' => [
        60,
        // Lost while the drainer runs, which has just looked for its tables.
        function (): void {
            $this->incompleteClickHouse('request_events');
            ($this->drainWith)(config('laradar.clickhouse.host'), config('laradar.clickhouse.database').'_incomplete');
        },
        fn () => ($this->drainWith)(null),
    ],
]);

it('quarantines a drain batch whose data ClickHouse refuses, unchanged, and continues with the next', function (string $table, string $condition, array $markers): void {
    $content = gzencode(($this->record)('/marker')."\nbroken");
    [$refused, $refusedId] = $this->acceptBatch($content);
    $sealed = basename(app(SealNextBatchAction::class)());
    $next = ($this->accept)();
    $this->refuseRows($table, $condition);

    $this->artisan('laradar:drain --once')->assertSuccessful();

    $source = "{$refused}_{$refusedId}";
    $entry = ['line' => 2, 'reason' => 'The line is not a JSON object.', 'data' => 'broken'];

    expect($this->spoolFiles('quarantine'))->toBe([$sealed])
        ->and($this->spoolFiles("quarantine/{$sealed}"))->toBe(["{$source}.gz", "{$source}.set-aside", ...$markers])
        ->and(file_get_contents($this->spoolPath("quarantine/{$sealed}/{$source}.gz")))->toBe($content)
        ->and(iterator_to_array(app(SetAsideFile::class)->entries($this->spoolPath("quarantine/{$sealed}/{$source}.set-aside"))))->toBe([$entry])
        ->and($this->storedFigures([$next]))->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1])
        ->and([...$this->spoolFiles('incoming'), ...$this->spoolFiles('sealed'), ...$this->spoolFiles('quarantine/records')])->toBe([])
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0]->level)->toBe('error')
        ->and($this->logged[0]->context)
        ->toBe(['drain_batch' => $sealed, 'exception' => ClickHouseException::class, 'code' => 6, 'error' => 'CANNOT_PARSE_TEXT'])
        ->and(json_encode($this->logged[0]))->not->toContain('marker');
})->with([
    'before anything is marked' => ['request_events', "path = '/marker'", []],
    'after its events are marked' => ['ingest_receipts', 'event_count = 1', ['request_events.stored']],
]);

it('passes over a waiting batch that is also in quarantine', function (): void {
    $refused = array_map(fn (): array => $this->acceptBatch(gzencode(($this->record)('/marker'))), range(1, 10));
    $spool = app(Spool::class);
    $spool->quarantine($spool->seal($spool->waiting()));

    // Their resends were confirmed before the originals were quarantined.
    foreach ($refused as [$environmentUuid, $batchId]) {
        touch($this->spoolPath("incoming/{$environmentUuid}_{$batchId}.gz"));
    }

    $next = ($this->accept)();

    expect($spool->waiting())->toHaveCount(1);

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$next]))->toMatchArray(['rows' => 4, 'receipts' => 1])
        ->and($this->storedFigures(array_column($refused, 0)))->toMatchArray(['rows' => 0, 'receipts' => 0])
        ->and($this->spoolFiles('incoming'))->toHaveCount(10);
});

it('stores a quarantined batch exactly once when it is replayed, whatever was stored of it', function (string $table, string $condition, bool $isSummarised, array $before): void {
    $content = gzencode(implode("\n", [($this->record)('/marker', ['duration' => 7]), 'broken', ($this->record)('/other', ['duration' => 5])]));
    [$environmentUuid, $batchId] = $this->acceptBatch($content);
    $clickHouse = app(ClickHouse::class);
    $this->refuseRows($table, $condition);

    if (! $isSummarised) {
        // Only once the batch is sealed: a drainer does not start without the view.
        $isDetached = false;
        app()->instance(Spool::class, $this->spool(
            afterChange: function () use ($clickHouse, &$isDetached): void {
                if (! $isDetached && $this->spoolFiles('sealed') !== []) {
                    $isDetached = true;
                    $clickHouse->statement('DETACH VIEW request_events_rollup SYNC');
                }
            },
        ));
    }

    try {
        $this->artisan('laradar:drain --once')->assertSuccessful();
    } finally {
        if (! $isSummarised) {
            app()->forgetInstance(Spool::class);
            $clickHouse->statement('ATTACH TABLE request_events_rollup');
        }
    }

    expect($this->spoolFiles('quarantine'))->toHaveCount(1)
        ->and($this->storedFigures([$environmentUuid]))->toMatchArray($before);

    $this->acceptAllRows();
    // Confirmed again before the batch was quarantined.
    file_put_contents($this->spoolPath("incoming/{$environmentUuid}_{$batchId}.gz"), $content);
    $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$environmentUuid]))->toBe([
        'rows' => 2, 'duration' => 12, 'summarised_rows' => 2, 'summarised_duration' => 12, 'received' => 2, 'receipts' => 1,
    ])
        ->and($this->spoolFiles('quarantine/records'))->toBe(["{$environmentUuid}_{$batchId}.set-aside"])
        ->and($this->spoolFiles('*'))->toBe([]);
})->with([
    // ClickHouse runs the views of a table in no fixed order, so the refusal may come before or after a summary.
    'its events' => ['request_events', "path = '/marker'", true, ['rows' => 2, 'receipts' => 0]],
    'its events, but not their summary' => ['request_events', "path = '/marker'", false, ['rows' => 2, 'summarised_rows' => 0, 'receipts' => 0]],
    'everything but a marker' => ['ingest_receipts', 'event_count = 2', true, ['rows' => 2, 'summarised_rows' => 2, 'receipts' => 1]],
]);

it('replays set-aside records, and keeps those that still cannot be read', function (): void {
    $broken = '{"broken": ';
    $some = $this->setAsideRecords([[3, ($this->record)('/a')], [5, $broken], [9, ($this->record)('/b')]]);
    $whole = $this->setAsideRecords([[0, recentBatch()]]);
    $damaged = $this->setAsideRecords([[0, 'damaged']]);

    // As the drain batches that set them aside did.
    app(ClickHouse::class)->insert('ingest_receipts', array_map(fn (array $batch): array => [
        'environment_uuid' => $batch[0], 'batch_id' => $batch[1], 'event_count' => 0, 'received_at' => now()->format('Y-m-d H:i:s.v'),
    ], [$some, $whole, $damaged]), Str::uuid7().':ingest_receipts');

    $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();

    expect($this->spoolFiles('replaying'))->toBe(['request'])
        ->and($this->spoolFiles('quarantine/records'))->toHaveCount(3);

    $this->artisan('laradar:drain --once')->assertSuccessful();

    $left = fn (array $batch): array => iterator_to_array(
        app(SetAsideFile::class)->entries($this->spoolPath('quarantine/records/'.implode('_', $batch).'.set-aside')),
    );

    expect(($this->storedPaths)($some[0]))->toBe(['/a', '/b'])
        ->and($this->storedFigures([$some[0]]))->toMatchArray(['rows' => 2, 'summarised_rows' => 2, 'received' => 2])
        ->and($this->storedFigures([$whole[0]]))->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4])
        ->and($this->storedFigures([$damaged[0]]))->toMatchArray(['rows' => 0, 'received' => 0])
        ->and($this->spoolFiles('quarantine/records'))->toHaveCount(2)
        ->and($left($some))->toBe([['line' => 5, 'reason' => 'The line is not a JSON object.', 'data' => $broken]])
        ->and($left($damaged))->toBe([['line' => 0, 'reason' => 'Unknown to an older version.', 'data' => 'damaged']])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('judges the age of a replayed record by the time of the replay', function (): void {
    // All three were set aside long ago: the first two were too far ahead then.
    $at = fn (DateTimeInterface $time): array => ['timestamp' => (int) $time->getPreciseTimestamp(6)];
    [$environmentUuid, $batchId] = $this->setAsideRecords([
        [1, ($this->record)('/tomorrow', $at(now()->addHours(23)))],
        [2, ($this->record)('/next week', $at(now()->addDays(7)))],
        [3, ($this->record)('/old', $at(now()->subDays(91)))],
    ]);

    $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
    $this->artisan('laradar:drain --once')->assertSuccessful();

    $left = iterator_to_array(app(SetAsideFile::class)->entries($this->spoolPath("quarantine/records/{$environmentUuid}_{$batchId}.set-aside")));

    expect(($this->storedPaths)($environmentUuid))->toBe(['/tomorrow'])
        ->and(array_column($left, 'line'))->toBe([2])
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0]->context)->toMatchArray(['set_aside' => 1, 'too_old' => 1]);
});

it('replays set-aside files in drain batches of five', function (): void {
    $environmentUuids = array_map(fn (): string => $this->setAsideRecords([[1, requestRecord()]])[0], range(1, 25));
    $spool = app(Spool::class);
    $spool->requestReplay();
    $spool->replayQuarantined();

    $sizes = array_map(fn (string $sealed): int => count($spool->sources($sealed)), $spool->files($this->spoolPath('sealed')));

    expect($sizes)->toBe([5, 5, 5, 5, 5]);

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures($environmentUuids))
        ->toMatchArray(['rows' => 25, 'summarised_rows' => 25, 'received' => 25, 'receipts' => 25])
        ->and([...$this->spoolFiles('*'), ...$this->spoolFiles('quarantine/records')])->toBe([]);
});

it('takes a request while a drainer is running, which acts on it once', function (): void {
    [$environmentUuid] = $this->setAsideRecords([[1, requestRecord()], [2, 'broken']]);
    Sleep::fake(syncWithCarbon: true);
    $sleeps = 0;
    $replays = 0;
    Sleep::whenFakingSleep(function () use (&$sleeps, &$replays): void {
        if (++$sleeps === 2) {
            // This process holds the lock as well.
            expect($this->spool()->lock())->toBeNull();
            Artisan::call('laradar:drain --retry-quarantined');
        }
    });
    Log::listen(function () use (&$replays): void {
        $replays++;
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    expect($this->storedFigures([$environmentUuid]))->toMatchArray(['rows' => 1, 'summarised_rows' => 1, 'received' => 1, 'receipts' => 1])
        ->and($replays)->toBe(1)
        ->and($this->spoolFiles('quarantine/records'))->toHaveCount(1)
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('sets unreadable data aside and stores everything else', function (string $content, int $stored): void {
    [$environmentUuid, $batchId] = $this->acceptBatch($content);
    $other = ($this->accept)();

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$environmentUuid]))
        ->toMatchArray(['rows' => $stored, 'summarised_rows' => $stored, 'received' => $stored, 'receipts' => 1])
        ->and($this->storedFigures([$other])['rows'])->toBe(4)
        ->and($this->spoolFiles('quarantine/records'))->toBe(["{$environmentUuid}_{$batchId}.set-aside"])
        ->and($this->spoolFiles('*'))->toBe([])
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0]->level)->toBe('warning')
        ->and($this->logged[0]->context)->toMatchArray(['set_aside' => 1, 'too_old' => 0])
        ->and(json_encode($this->logged[0]))->not->toContain('marker');
})->with([
    'damaged' => [fn (): string => substr(recentBatch(), 0, -20), 0],
    'unknown type after a good record' => [fn (): string => gzencode(requestRecord()."\n".'{"v":1,"type":"marker"}'), 1],
]);

it('says why the spool cannot be used', function (): void {
    ($this->accept)();
    chmod($this->spoolPath('sealed'), 0500);

    try {
        $this->artisan('laradar:drain --once')->assertFailed();
    } finally {
        chmod($this->spoolPath('sealed'), 0770);
    }

    expect($this->logged)->toHaveCount(1)
        ->and($this->logged[0]->context['message'])->toStartWith("Could not move {$this->spoolPath('sealing')} to ");

    $this->artisan('laradar:drain --once')->assertSuccessful();
});

it('waits and retries the same batch, and stops after an hour', function (): void {
    $this->freezeTime();
    $startedAt = now();
    $environmentUuid = ($this->accept)();
    $sealed = app(SealNextBatchAction::class)();

    $unreachable = new ClickHouse(config('laradar.clickhouse.host'), 1, config('laradar.clickhouse.database'), 'default', '');
    app()->when([DrainSealedBatchAction::class, RepairBatchAction::class])->needs(ClickHouse::class)->give(fn (): ClickHouse => $unreachable);

    $waits = [];
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function ($duration) use (&$waits, $unreachable): void {
        $waits[] = (int) $duration->totalSeconds;

        if (count($waits) === 2) {
            ($this->bringBack)($unreachable, config('laradar.clickhouse.port'));
        }
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    expect(array_slice($waits, 0, 4))->toBe([5, 5, 1, 1])
        ->and((int) $startedAt->diffInSeconds(now()))->toBe(3600)
        ->and(array_map(fn ($message) => $message->context['drain_batch'], $this->logged))->toBe([basename($sealed), basename($sealed)])
        ->and($this->storedFigures([$environmentUuid]))
        ->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1]);
});

it('takes nothing more while the disk of the spool is almost full, and goes on once there is space', function (Closure $prepare, array $expected): void {
    $environmentUuid = $prepare->call($this);
    $before = [...$this->spoolFiles('*'), ...$this->spoolFiles('quarantine/records')];
    $this->freeBytes = Spool::RESERVE_BYTES - 1;

    $waits = [];
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function ($duration) use (&$waits, $before): void {
        $waits[] = [
            (int) $duration->totalSeconds,
            [...$this->spoolFiles('*'), ...$this->spoolFiles('quarantine/records')] === $before,
        ];

        if (count($waits) === 13) {
            $this->freeBytes = Spool::RESERVE_BYTES;
        }
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    // It says so at first, and again after a minute.
    $errors = array_values(array_filter($this->logged, fn ($message): bool => $message->level === 'error'));
    expect(array_slice($waits, 0, 14))->toBe([...array_fill(0, 13, [5, true]), [1, false]])
        ->and(array_map(fn ($message): array => $message->context, $errors))
        ->toBe(array_fill(0, 2, ['needed_bytes' => 268_435_456]))
        ->and($this->logged[0]->message)->toStartWith('The disk of the spool is almost full')
        ->and($this->storedFigures([$environmentUuid]))->toMatchArray($expected)
        ->and($this->spoolFiles('*'))->toBe([]);
})->with([
    'a batch that waits' => [
        fn (): string => ($this->accept)(),
        ['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1],
    ],
    'a replay that was asked for' => [
        function (): string {
            [$environmentUuid] = $this->setAsideRecords([[1, requestRecord()]]);
            Artisan::call('laradar:drain --retry-quarantined');

            return $environmentUuid;
        },
        ['rows' => 1, 'summarised_rows' => 1, 'received' => 1, 'receipts' => 1],
    ],
]);

it('finishes what is sealed when the disk of the spool is almost full, and only then waits', function (): void {
    $sealed = ($this->accept)();
    app(SealNextBatchAction::class)();
    $waiting = ($this->accept)();
    $this->freeBytes = 0;

    $this->artisan('laradar:drain --once')->assertFailed();

    expect($this->storedFigures([$sealed]))->toMatchArray(['rows' => 4, 'receipts' => 1])
        ->and($this->storedFigures([$waiting]))->toMatchArray(['rows' => 0, 'receipts' => 0])
        ->and($this->spoolFiles('sealed'))->toBe([])
        ->and($this->spoolFiles('incoming'))->toHaveCount(1)
        ->and($this->logged)->toHaveCount(1);
});

it('always has room to drain what was accepted, also without a floor', function (): void {
    $batchBytes = 100 * 1024 ** 2;
    $accepted = [];
    $fits = function () use ($batchBytes): bool {
        // As if each batch took that much of a disk with 1 GB free.
        $this->freeBytes = 1024 ** 3 - $batchBytes * count($this->spoolFiles('incoming'));

        return $this->freeBytes >= Spool::LEAST_FLOOR_BYTES;
    };

    // Nothing is drained meanwhile.
    while ($fits()) {
        $accepted[] = ($this->accept)();
    }

    expect($accepted)->toHaveCount(6)
        ->and($this->accept)->toThrow(InsufficientSpaceException::class)
        ->and($this->freeBytes)->toBeGreaterThan(Spool::RESERVE_BYTES);

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures($accepted))->toMatchArray(['rows' => 24, 'summarised_rows' => 24, 'received' => 24, 'receipts' => 6])
        ->and($fits())->toBeTrue()
        ->and(($this->accept)())->toBeString();
});

it('says at once that the disk is almost full when that happens again', function (): void {
    ($this->accept)();
    $this->freeBytes = 0;
    $waits = 0;
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function () use (&$waits): void {
        if (++$waits === 1) {
            $this->freeBytes = Spool::RESERVE_BYTES;
        } elseif ($waits === 2) {
            $this->freeBytes = Spool::LEAST_FLOOR_BYTES;
            ($this->accept)();
            $this->freeBytes = 0;
        } elseif ($waits === 3) {
            $this->freeBytes = Spool::RESERVE_BYTES;
        }
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    expect(array_column($this->logged, 'level'))->toBe(['error', 'error']);
});

it('says nothing about an almost full disk while nothing waits', function (): void {
    $this->freeBytes = 0;

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->logged)->toBe([]);
});

it('ends by itself when it is told to stop while it waits for free space', function (int $signal): void {
    ($this->accept)();
    $this->freeBytes = 0;
    $waits = 0;
    // While tests run, Laravel would not listen to signals.
    Signals::resolveAvailabilityUsing(fn (): bool => true);
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function () use (&$waits, $signal): void {
        if (++$waits === 2) {
            posix_kill(posix_getpid(), $signal);
        }
    });

    // The drainer also calls the handler it finds, and that of Pest ends the run.
    $handler = pcntl_signal_get_handler($signal);
    pcntl_signal($signal, SIG_DFL);

    try {
        $this->artisan('laradar:drain')->assertSuccessful();
    } finally {
        pcntl_signal($signal, $handler);
    }

    expect($waits)->toBe(2)->and($this->spoolFiles('incoming'))->toHaveCount(1);
})->with(['SIGTERM' => SIGTERM, 'SIGINT' => SIGINT]);

it('ends by itself when it is told to stop', function (int $signal): void {
    $environmentUuid = ($this->accept)();
    $drainer = new Process([PHP_BINARY, '-d', 'auto_prepend_file='.base_path('tests/free-disk.php'), 'artisan', 'laradar:drain'], base_path(), [
        // In `testing`, Laravel does not listen to signals.
        'APP_ENV' => 'local',
        'CLICKHOUSE_DATABASE' => config('laradar.clickhouse.database'),
        'LARADAR_SPOOL_PATH' => $this->spoolPath(),
        'LARADAR_SPOOL_MIN_FREE_BYTES' => '0',
        'LOG_CHANNEL' => 'stderr',
    ]);
    $drainer->start();

    try {
        // Afterwards it only waits for more.
        $giveUpAt = microtime(true) + 60;

        while ($this->spoolFiles('*') !== [] && $drainer->isRunning() && microtime(true) < $giveUpAt) {
            usleep(20_000);
        }

        expect($this->spoolFiles('*'))->toBe([], $drainer->getErrorOutput());

        $drainer->signal($signal);
        $toldAt = microtime(true);
        $drainer->wait();

        expect($drainer->hasBeenSignaled())->toBeFalse()
            ->and($drainer->getExitCode())->toBe(0, $drainer->getErrorOutput())
            ->and(microtime(true) - $toldAt)->toBeLessThan(5.0)
            ->and($this->storedFigures([$environmentUuid]))
            ->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1]);
    } finally {
        $drainer->stop(0);
    }
})->with(['SIGTERM' => SIGTERM, 'SIGINT' => SIGINT]);

it('needs neither PostgreSQL nor the cache', function (): void {
    $environmentUuid = ($this->accept)();
    $default = config('database.default');
    config([
        'database.connections.unreachable' => [...config("database.connections.{$default}"), 'port' => 1],
        'database.default' => 'unreachable',
        'cache.default' => 'database',
        'cache.stores.database.connection' => null,
    ]);

    try {
        expect(fn () => Cache::get('anything'))->toThrow(PDOException::class);
        $this->artisan('laradar:drain --once')->assertSuccessful();
    } finally {
        config(['database.default' => $default]);
    }

    expect(($this->storedPaths)($environmentUuid))->toHaveCount(4);
});
