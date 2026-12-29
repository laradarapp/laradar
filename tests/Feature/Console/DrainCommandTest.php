<?php

declare(strict_types=1);

use App\Actions\Ingest\SealNextBatchAction;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\Spool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->accept = fn (?string $content = null): string => $this->acceptBatch($content ?? recentBatch())[0];

    $this->record = fn (string $path, array $changes = []): string => requestRecord(['path' => $path, ...$changes]);

    $this->storedPaths = fn (string $environmentUuid): array => array_column($this->clickHouseRows(
        "SELECT path FROM request_events WHERE environment_uuid = '{$environmentUuid}' ORDER BY path",
    ), 'path');

    $this->useClickHouseDatabase = function (string $database): void {
        config(['laradar.clickhouse.database' => $database]);
        app()->forgetInstance(ClickHouse::class);
    };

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

it('stores a backlog of 90 days, skips older events, and stores it only once when it is drained again', function (): void {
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
});

it('deletes a batch that holds no records at all', function (): void {
    ($this->accept)(gzencode("\n"));

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->spoolFiles('*'))->toBe([]);
});

it('drains a backlog larger than one drain batch, oldest first', function (): void {
    $environmentUuids = array_map(fn (): string => ($this->accept)(), range(1, 12));

    $sealed = app(Spool::class)->seal(array_slice(app(Spool::class)->waiting(), 0, 10));

    expect(array_map(fn (string $file): string => strstr(basename($file), '_', true), app(Spool::class)->sources($sealed)))
        ->toEqualCanonicalizing(array_slice($environmentUuids, 0, 10));

    $this->artisan('laradar:drain --once')->assertSuccessful();

    foreach ($environmentUuids as $environmentUuid) {
        expect(($this->storedPaths)($environmentUuid))->toHaveCount(4);
    }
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
    $post = function () use ($environment): void {
        $content = recentBatch();
        $this->call('POST', '/api/v1/ingest', server: $this->transformHeadersToServerVars([
            'Authorization' => "Bearer {$environment->token}",
            'Laradar-Batch-Id' => (string) Str::uuid7(),
            'Laradar-Content-SHA256' => hash('sha256', $content),
        ]), content: $content)->assertStatus(202);
    };
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    $post();
    $this->artisan('laradar:drain --once')->assertFailed();
    $post();
    $this->artisan('laradar:drain --once')->assertFailed();

    expect($this->spoolFiles('incoming'))->toHaveCount(2);

    config(['laradar.clickhouse.port' => $port]);
    app()->forgetInstance(ClickHouse::class);
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$environment->uuid]))
        ->toMatchArray(['rows' => 8, 'summarised_rows' => 8, 'received' => 8, 'receipts' => 2])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('works through a backlog without pausing', function (): void {
    foreach (range(1, 25) as $batch) {
        ($this->accept)();
    }

    $waiting = [];
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function () use (&$waiting): void {
        $waiting[] = count($this->spoolFiles('incoming'));
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    expect(array_slice($waiting, 0, 3))->toBe([5, 0, 0]);
});

it('keeps a refused batch unchanged and stores it once afterwards', function (): void {
    $database = config('laradar.clickhouse.database');
    $environmentUuid = ($this->accept)(gzencode(($this->record)('/marker')));
    app(SealNextBatchAction::class)();
    ($this->useClickHouseDatabase)('laradar_test_missing');

    $this->artisan('laradar:drain --once')->assertFailed();

    $sealed = $this->spoolFiles('sealed');
    $files = $this->spoolFiles('sealed/*');

    expect($sealed)->toHaveCount(1)
        ->and($files)->toHaveCount(1)
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0]->context['drain_batch'])->toBe($sealed[0])
        ->and($this->logged[0]->context['error'])->toBe('UNKNOWN_DATABASE')
        ->and(json_encode($this->logged[0]))->not->toContain('marker');

    $this->artisan('laradar:drain --once')->assertFailed();

    expect($this->spoolFiles('sealed'))->toBe($sealed)
        ->and($this->spoolFiles('sealed/*'))->toBe($files);

    ($this->useClickHouseDatabase)($database);
    $this->artisan('laradar:drain --once')->assertSuccessful();
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect(($this->storedPaths)($environmentUuid))->toBe(['/marker'])
        ->and($this->spoolFiles('sealed'))->toBe([]);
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

    $port = config('laradar.clickhouse.port');
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    $waits = [];
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function ($duration) use (&$waits, $port): void {
        $waits[] = (int) $duration->totalSeconds;

        // ClickHouse comes back during the second wait.
        if (count($waits) === 2) {
            (new ReflectionProperty(ClickHouse::class, 'client'))->getValue(app(ClickHouse::class))
                ->transport()->setHost(config('laradar.clickhouse.host'), $port);
        }
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    config(['laradar.clickhouse.port' => $port]);

    expect(array_slice($waits, 0, 4))->toBe([5, 5, 1, 1])
        ->and((int) $startedAt->diffInSeconds(now()))->toBe(3600)
        ->and(array_map(fn ($message) => $message->context['drain_batch'], $this->logged))->toBe([basename($sealed), basename($sealed)])
        ->and($this->storedFigures([$environmentUuid]))
        ->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 4, 'receipts' => 1]);
});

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
