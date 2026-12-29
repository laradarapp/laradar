<?php

declare(strict_types=1);

use App\Actions\Ingest\SealNextBatchAction;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\Spool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->accept = function (?string $content = null): string {
        $environmentUuid = (string) Str::uuid();
        $content ??= recentBatch();

        $body = fopen('php://memory', 'w+b');
        fwrite($body, $content);
        rewind($body);

        app(Spool::class)->accept($environmentUuid, (string) Str::uuid7(), hash('sha256', $content), $body);

        return $environmentUuid;
    };

    $this->record = fn (string $path, array $changes = []): string => json_encode([
        ...json_decode(formatFixture('chunk-no-final-newline.ndjson'), true),
        'timestamp' => (int) now()->getPreciseTimestamp(6),
        'path' => $path,
        ...$changes,
    ]);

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

it('stores records whose numbers do not fit their columns, together with the rest', function (): void {
    $environmentUuid = ($this->accept)(gzencode(implode("\n", [
        ($this->record)('/a'),
        ($this->record)('/b', ['status' => 70_000, 'duration' => -1, 'timestamp' => -500_000]),
        ($this->record)('/c', ['status' => -1, 'duration' => 1e30, 'timestamp' => PHP_INT_MAX]),
    ])));

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->clickHouseRows(<<<SQL
        SELECT path, status, toString(duration) AS duration, toString(timestamp) AS timestamp, toString(toDate(timestamp)) AS day
        FROM request_events WHERE environment_uuid = '{$environmentUuid}' AND path != '/a' ORDER BY path
        SQL))->toBe([
        ['path' => '/b', 'status' => 65_535, 'duration' => '0', 'timestamp' => '1970-01-01 00:00:00.000000', 'day' => '1970-01-01'],
        ['path' => '/c', 'status' => 0, 'duration' => (string) PHP_INT_MAX, 'timestamp' => '2149-06-06 23:59:59.999999', 'day' => '2149-06-06'],
    ])
        ->and(($this->storedPaths)($environmentUuid))->toBe(['/a', '/b', '/c'])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('stores a backlog of more than 100 days, and only once when it is drained again', function (): void {
    $environmentUuid = ($this->accept)(gzencode(implode("\n", array_map(
        fn (int $day): string => ($this->record)("/{$day}", ['timestamp' => now()->addDays($day)->getTimestamp() * 1_000_000]),
        range(1, 120),
    ))));
    $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());
    File::copyDirectory($sealed, $this->spoolPath('copy'));

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect(($this->storedPaths)($environmentUuid))->toHaveCount(120)
        ->and($this->spoolFiles('sealed'))->toBe([]);

    // As after a crash between the insert and the deletion.
    rename($this->spoolPath('copy'), $sealed);
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect(($this->storedPaths)($environmentUuid))->toHaveCount(120)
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

it('seals files that an interrupted run left in sealing', function (): void {
    $left = ($this->accept)();
    $name = $this->spoolFiles('incoming')[0];
    rename($this->spoolPath("incoming/{$name}"), $this->spoolPath("sealing/{$name}"));
    $new = ($this->accept)();

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect(($this->storedPaths)($left))->toHaveCount(4)
        ->and(($this->storedPaths)($new))->toHaveCount(4);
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

it('keeps an unreadable batch and says which one it is', function (string $content): void {
    $environmentUuid = ($this->accept)($content);

    $this->artisan('laradar:drain --once')->assertFailed();

    expect($this->spoolFiles('sealed/*'))->toHaveCount(1)
        ->and(($this->storedPaths)($environmentUuid))->toBe([])
        ->and($this->logged[0]->context['drain_batch'])->toBe($this->spoolFiles('sealed')[0])
        ->and($this->logged[0]->context['message'])->not->toBeEmpty()
        ->and(json_encode($this->logged[0]))->not->toContain('marker');
})->with([
    'damaged' => fn (): string => substr(formatFixture('batch.ndjson.gz'), 0, -20),
    'unknown type after a good record' => fn (): string => gzencode(
        formatFixture('chunk-no-final-newline.ndjson')."\n".'{"v":1,"type":"marker"}',
    ),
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
    $environmentUuid = ($this->accept)('damaged');

    $waits = [];
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function ($duration) use (&$waits): void {
        $waits[] = (int) $duration->totalSeconds;

        // The fault goes away during the second wait.
        if (count($waits) === 2) {
            file_put_contents(
                $this->spoolPath('sealed/'.$this->spoolFiles('sealed')[0].'/'.$this->spoolFiles('sealed/*')[0]),
                recentBatch(),
            );
        }
    });

    $this->artisan('laradar:drain')->assertSuccessful();

    expect(array_slice($waits, 0, 4))->toBe([5, 5, 1, 1])
        ->and((int) $startedAt->diffInSeconds(now()))->toBe(3600)
        ->and(array_unique(array_map(fn ($message) => $message->context['drain_batch'], $this->logged)))->toHaveCount(1)
        ->and(($this->storedPaths)($environmentUuid))->toHaveCount(4);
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
