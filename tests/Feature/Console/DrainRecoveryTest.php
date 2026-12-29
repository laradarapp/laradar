<?php

declare(strict_types=1);

use App\DTOs\Events\RequestEventDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\SetAsideFile;
use App\Services\Spool\Spool;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/**
 * Kills a real drainer after every single change it makes to the spool, each time on fresh data, and lets the
 * next drainer finish. A step that is added later is covered without a change here.
 *
 * The child dies by a real SIGKILL, so no finally block or destructor tidies up on its way out. It must not end
 * in any other way either: a normal exit would close the PostgreSQL connection it shares with this process.
 *
 * @param  Closure(): mixed  $prepare  fills the spool and returns what $assert needs
 * @param  Closure(mixed): void  $assert
 */
function killAtEveryChange(Closure $prepare, Closure $assert): void
{
    for ($change = 1; true; $change++) {
        $prepared = $prepare();
        $child = pcntl_fork();

        if ($child === 0) {
            drainUntilKilled($change);
        }

        pcntl_waitpid($child, $status);
        $wasKilled = pcntl_wifsignaled($status) && pcntl_wtermsig($status) === SIGKILL;

        // Anything else than a kill or a clean end is a fault of the drainer, not a finished run.
        expect($wasKilled || (pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0))
            ->toBeTrue("The drainer ended with wait status {$status} before change {$change}.");

        test()->artisan('laradar:drain --once')->assertSuccessful();
        $assert($prepared, "after change {$change}");

        if (! $wasKilled) {
            expect($change)->toBeGreaterThan(1, 'The drainer was never killed.');

            return;
        }
    }
}

function drainUntilKilled(int $change): never
{
    try {
        $changes = 0;
        app()->instance(Spool::class, new Spool(
            config('laradar.spool.path'),
            minimumFreeBytes: 0,
            afterChange: function () use (&$changes, $change): void {
                if (++$changes === $change) {
                    posix_kill(posix_getpid(), SIGKILL);
                }
            },
        ));
        // The parent keeps using its own connection.
        app()->forgetInstance(ClickHouse::class);

        $status = Artisan::call('laradar:drain', ['--once' => true]);
    } catch (Throwable) {
        $status = 99;
    }

    // Replaces this process without running a destructor.
    pcntl_exec('/bin/sh', ['-c', "exit {$status}"]);
    posix_kill(posix_getpid(), SIGTERM);
    exit(98);
}

/**
 * Each event type adds its table, its source name in the summary, and a record of a given age and duration.
 */
dataset('recorded events', [
    'request' => [
        'request_events',
        'request',
        fn (int $daysAgo, int $duration): string => requestRecord([
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'duration' => $duration,
        ]),
    ],
]);

it('stores every event exactly once wherever the drainer is killed', function (string $table, string $source, Closure $record): void {
    killAtEveryChange(
        prepare: function () use ($record): array {
            [$first] = $this->acceptBatch(gzencode(implode("\n", [$record(0, 1), $record(1, 10), 'broken', $record(2, 100)])));
            [$second] = $this->acceptBatch(gzencode(implode("\n", [$record(0, 1_000), $record(2, 10_000)])));
            [$damaged] = $this->acceptBatch(substr(gzencode($record(0, 1_000_000)), 0, -4));
            $resent = $this->acceptBatch(gzencode($record(0, 100_000)));

            app(ClickHouse::class)->insert('ingest_receipts', [[
                'environment_uuid' => $resent[0],
                'batch_id' => $resent[1],
                'event_count' => 1,
                'received_at' => now()->format('Y-m-d H:i:s.v'),
            ]], Str::uuid7().':ingest_receipts');

            return [$first, $second, $damaged, $resent[0]];
        },
        assert: function (array $prepared, string $when) use ($table, $source): void {
            [$first, $second, $damaged, $resent] = $prepared;

            expect($this->storedFigures([$first], $table, $source))->toBe([
                'rows' => 3, 'duration' => 111, 'summarised_rows' => 3, 'summarised_duration' => 111, 'received' => 3, 'receipts' => 1,
            ], $when)
                ->and($this->storedFigures([$second], $table, $source))->toBe([
                    'rows' => 2, 'duration' => 11_000, 'summarised_rows' => 2, 'summarised_duration' => 11_000, 'received' => 2, 'receipts' => 1,
                ], $when)
                ->and($this->storedFigures([$damaged], $table, $source))->toBe([
                    'rows' => 0, 'duration' => 0, 'summarised_rows' => 0, 'summarised_duration' => 0, 'received' => 0, 'receipts' => 1,
                ], $when)
                // It was stored before this test, as far as the drainer can know.
                ->and($this->storedFigures([$resent], $table, $source))->toBe([
                    'rows' => 0, 'duration' => 0, 'summarised_rows' => 0, 'summarised_duration' => 0, 'received' => 1, 'receipts' => 1,
                ], $when)
                ->and($this->spoolFiles('*'))->toBe([], $when);

            $setAside = fn (string $environmentUuid): array => array_merge(...array_map(
                fn (string $path): array => iterator_to_array(app(SetAsideFile::class)->entries($path)),
                glob($this->spoolPath("quarantine/records/{$environmentUuid}_*.set-aside")),
            ));

            expect($setAside($first))->toBe([
                ['line' => 3, 'reason' => 'The line is not a JSON object.', 'data' => 'broken'],
            ], $when)
                ->and(array_column($setAside($damaged), 'line'))->toBe([0], $when)
                ->and($setAside($second))->toBe([], $when);
        },
    );
})->with('recorded events');

it('keeps an earlier decision even if it can now read those records', function (string $table, string $source, Closure $record, bool $isInserted, bool $isMarked): void {
    $lines = [$record(0, 1), $record(1, 10), $record(2, 100)];
    [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", $lines)));
    $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());
    [$file] = app(Spool::class)->sources($sealed);

    // As an older version left it, which could not read the second line.
    $entry = ['line' => 2, 'reason' => 'Unknown to the older version.', 'data' => $lines[1]];
    app(Spool::class)->decide($file, [$entry]);

    if ($isInserted) {
        $rows = array_map(
            fn (string $line): array => RequestEventDto::fromRecord($environmentUuid, json_decode($line, true))->toRow(),
            [$lines[0], $lines[2]],
        );
        app(ClickHouse::class)->insert($table, $rows, basename($sealed).":{$table}");
    }

    if ($isMarked) {
        app(Spool::class)->markStored($sealed, $table);
    }

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$environmentUuid], $table, $source))->toBe([
        'rows' => 2, 'duration' => 101, 'summarised_rows' => 2, 'summarised_duration' => 101, 'received' => 2, 'receipts' => 1,
    ])
        ->and(iterator_to_array(app(SetAsideFile::class)->entries($this->spoolPath('quarantine/records/'.$this->spoolFiles('quarantine/records')[0]))))
        ->toBe([$entry])
        ->and($this->spoolFiles('*'))->toBe([]);
})->with('recorded events')->with([
    'before the insert' => [false, false],
    'between the insert and its marker' => [true, false],
    'after the marker' => [true, true],
]);
