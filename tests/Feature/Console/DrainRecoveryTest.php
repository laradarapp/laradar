<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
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
            [$first] = $this->acceptBatch(gzencode(implode("\n", [$record(0, 1), $record(1, 10), $record(2, 100)])));
            [$second] = $this->acceptBatch(gzencode(implode("\n", [$record(0, 1_000), $record(2, 10_000)])));
            $resent = $this->acceptBatch(gzencode($record(0, 100_000)));

            app(ClickHouse::class)->insert('ingest_receipts', [[
                'environment_uuid' => $resent[0],
                'batch_id' => $resent[1],
                'event_count' => 1,
                'received_at' => now()->format('Y-m-d H:i:s.v'),
            ]], Str::uuid7().':ingest_receipts');

            return [$first, $second, $resent[0]];
        },
        assert: function (array $prepared, string $when) use ($table, $source): void {
            [$first, $second, $resent] = $prepared;

            expect($this->storedFigures([$first], $table, $source))->toBe([
                'rows' => 3, 'duration' => 111, 'summarised_rows' => 3, 'summarised_duration' => 111, 'received' => 3, 'receipts' => 1,
            ], $when)
                ->and($this->storedFigures([$second], $table, $source))->toBe([
                    'rows' => 2, 'duration' => 11_000, 'summarised_rows' => 2, 'summarised_duration' => 11_000, 'received' => 2, 'receipts' => 1,
                ], $when)
                // It was stored before this test, as far as the drainer can know.
                ->and($this->storedFigures([$resent], $table, $source))->toBe([
                    'rows' => 0, 'duration' => 0, 'summarised_rows' => 0, 'summarised_duration' => 0, 'received' => 1, 'receipts' => 1,
                ], $when)
                ->and($this->spoolFiles('*'))->toBe([], $when);
        },
    );
})->with('recorded events');
