<?php

declare(strict_types=1);

use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\SealNextBatchAction;
use App\DTOs\Ingest\RepairPausesDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\RecordDecoder;
use App\Services\Spool\SetAsideFile;
use App\Services\Spool\Spool;
use Illuminate\Console\Signals;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** What a drainer that was told to stop ends with: during its first drain batch or before it, and later. */
const STOPPED_EARLY = 10;
const STOPPED_LATER = 11;
const STOPPED = [STOPPED_EARLY, STOPPED_LATER];

/**
 * Kills a real drainer after every single change it makes to the spool, and after every insert, deletion and rebuild, each
 * time on fresh data, and lets the next drainer finish. A step that is added later is covered without a change here. Another command than the
 * drainer is killed the same way, and run again before the drainer.
 *
 * The child dies by a real SIGKILL, so no finally block or destructor tidies up on its way out. It must not end
 * in any other way either: a normal exit would close the PostgreSQL connection it shares with this process.
 *
 * With a signal that the drainer obeys, it sends itself that one and lives on until it stops. Its exit status then says
 * that it did, and when.
 *
 * @param  Closure(): mixed  $prepare  fills the spool and returns what $assert needs
 * @param  Closure(mixed, string): void  $assert
 * @param  Closure(mixed): int|null  $exitStatus  for such a signal: called when it is sent, for the exit status. Not 0
 * @param  Closure(mixed, int, string): void|null  $assertStopped  gets that status, before the next drainer runs
 */
function killAtEveryChange(
    Closure $prepare,
    Closure $assert,
    string $command = 'laradar:drain --once',
    int $signal = SIGKILL,
    ?Closure $exitStatus = null,
    ?Closure $assertStopped = null,
): void {
    for ($change = 1; true; $change++) {
        $prepared = $prepare();
        $child = pcntl_fork();

        if ($child === 0) {
            runUntilKilled($command, $change, $signal, $exitStatus === null ? null : fn (): int => $exitStatus($prepared));
        }

        pcntl_waitpid($child, $status);
        $wasKilled = pcntl_wifsignaled($status) && pcntl_wtermsig($status) === SIGKILL;
        $wasStopped = $exitStatus !== null && pcntl_wifexited($status) && in_array(pcntl_wexitstatus($status), STOPPED, true);

        // Anything else than a kill, a stop or a clean end is a fault of the drainer, not a finished run.
        expect(($signal === SIGKILL ? $wasKilled : $wasStopped) || (pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0))
            ->toBeTrue("The drainer ended with wait status {$status} before change {$change}.");

        if ($wasStopped) {
            $assertStopped($prepared, pcntl_wexitstatus($status), "after change {$change}");
        }

        foreach (array_unique([$command, 'laradar:drain --once']) as $next) {
            test()->artisan($next)->assertSuccessful();
        }

        $assert($prepared, "after change {$change}");

        if (! $wasKilled && ! $wasStopped) {
            expect($change)->toBeGreaterThan(1, 'The drainer was never killed.');

            return;
        }
    }
}

/**
 * @param  Closure(): int|null  $exitStatus
 */
function runUntilKilled(string $command, int $change, int $signal, ?Closure $exitStatus): never
{
    try {
        $changes = 0;
        $stopped = null;
        // While tests run, Laravel would not listen to signals.
        Signals::resolveAvailabilityUsing(fn (): bool => true);
        $afterChange = function () use (&$changes, &$stopped, $change, $signal, $exitStatus): void {
            if (++$changes === $change) {
                $stopped = $exitStatus === null ? null : $exitStatus();
                posix_kill(posix_getpid(), $signal);
            }
        };
        app()->instance(Spool::class, test()->spool($afterChange));
        // The parent keeps using its own connection.
        app()->instance(ClickHouse::class, test()->clickHouse($afterChange));

        $status = Artisan::call($command) ?: $stopped ?? 0;
    } catch (Throwable) {
        $status = 99;
    }

    // Replaces this process without running a destructor.
    pcntl_exec('/bin/sh', ['-c', "exit {$status}"]);
    posix_kill(posix_getpid(), SIGTERM);
    exit(98);
}

/**
 * @return array<string, int|string> the row that a drainer makes of a current record
 */
function decodedRow(string $line, string $environmentUuid): array
{
    return app(RecordDecoder::class)->decode($line, $environmentUuid, (int) now()->getPreciseTimestamp(6))->toRow();
}

beforeEach(function (): void {
    // Once, before a test adds a thousand partitions, or the drainer would take a minute to change them all.
    app(ApplyRetentionAction::class)();

    // So many repairs, each asking without a pause whether its deletion has ended, would use up the ports of this machine.
    app()->instance(RepairPausesDto::class, new RepairPausesDto(betweenAnswers: 0, whileDeleting: [0.02]));
});

it('stores every event exactly once wherever the drainer is killed', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    killAtEveryChange(
        prepare: function () use ($record): array {
            [$first] = $this->acceptBatch(gzencode(implode("\n", [$record(0, 1), $record(1, 10), 'broken', $record(2, 100)])));
            [$second] = $this->acceptBatch(gzencode(implode("\n", [$record(0, 1_000), $record(2, 10_000)])));
            [$damaged] = $this->acceptBatch(substr(gzencode($record(0, 1_000_000)), 0, -4));
            [$tooMuch] = $this->acceptBatch(gzencode($record(0, 10_000_000).str_repeat("\nx", 20_000)));
            $resent = $this->acceptBatch(gzencode($record(0, 100_000)));

            app(ClickHouse::class)->insert('ingest_receipts', [[
                'environment_uuid' => $resent[0],
                'batch_id' => $resent[1],
                'event_count' => 1,
                'received_at' => now()->format('Y-m-d H:i:s.v'),
            ]], Str::uuid7().':ingest_receipts');

            return [$first, $second, $damaged, $tooMuch, $resent[0]];
        },
        assert: function (array $prepared, string $when) use ($table, $source, $hasDuration): void {
            [$first, $second, $damaged, $tooMuch, $resent] = $prepared;

            expect($this->storedFigures([$first], $table, $source, $hasDuration))->toBe([
                'rows' => 3, 'duration' => 111, 'summarised_rows' => 3, 'summarised_duration' => 111, 'received' => 3, 'receipts' => 1,
            ], $when)
                ->and($this->storedFigures([$second], $table, $source, $hasDuration))->toBe([
                    'rows' => 2, 'duration' => 11_000, 'summarised_rows' => 2, 'summarised_duration' => 11_000, 'received' => 2, 'receipts' => 1,
                ], $when)
                ->and($this->storedFigures([$damaged], $table, $source, $hasDuration))->toBe([
                    'rows' => 0, 'duration' => 0, 'summarised_rows' => 0, 'summarised_duration' => 0, 'received' => 0, 'receipts' => 1,
                ], $when)
                // Its one readable record waits with the rest of it.
                ->and($this->storedFigures([$tooMuch], $table, $source, $hasDuration))->toBe([
                    'rows' => 0, 'duration' => 0, 'summarised_rows' => 0, 'summarised_duration' => 0, 'received' => 0, 'receipts' => 1,
                ], $when)
                // It was stored before this test, as far as the drainer can know.
                ->and($this->storedFigures([$resent], $table, $source, $hasDuration))->toBe([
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
                ->and(array_column($setAside($tooMuch), 'line'))->toBe([0], $when)
                ->and($setAside($second))->toBe([], $when);
        },
    );
})->with('recorded events');

it('finishes the drain batch it has begun wherever it is told to stop, and begins no other', function (): void {
    $figures = fn (int $number): array => [
        'rows' => 1, 'duration' => $number, 'summarised_rows' => 1, 'summarised_duration' => $number, 'received' => 1, 'receipts' => 1,
    ];
    $statuses = [];

    killAtEveryChange(
        // One more than a drain batch holds. All of one day, because each insert makes a part for every day.
        prepare: fn (): array => array_map(
            fn (int $number): string => $this->acceptBatch(gzencode(requestRecord(['duration' => $number])))[0],
            range(1, SealNextBatchAction::BATCHES + 1),
        ),
        assert: function (array $environmentUuids, string $when) use ($figures): void {
            foreach ($environmentUuids as $index => $environmentUuid) {
                expect($this->storedFigures([$environmentUuid]))->toBe($figures($index + 1), $when);
            }

            expect([...$this->spoolFiles('*'), ...$this->spoolFiles('quarantine/records')])->toBe([], $when);
        },
        signal: SIGTERM,
        exitStatus: fn (array $environmentUuids): int => glob($this->spoolPath('incoming/'.end($environmentUuids).'_*')) === []
            ? STOPPED_LATER
            : STOPPED_EARLY,
        assertStopped: function (array $environmentUuids, int $status, string $when) use ($figures, &$statuses): void {
            $statuses[] = $status;
            $waiting = array_map(fn (string $file): string => strstr($file, '_', true), $this->spoolFiles('incoming'));
            $begun = array_diff($environmentUuids, $waiting);

            expect([...$this->spoolFiles('sealed'), ...$this->spoolFiles('sealing')])->toBe([], $when)
                ->and(in_array(end($environmentUuids), $waiting, true))->toBe($status === STOPPED_EARLY, $when);

            foreach ($begun as $index => $environmentUuid) {
                expect($this->storedFigures([$environmentUuid]))->toBe($figures($index + 1), $when);
            }
        },
    );

    expect(array_values(array_unique($statuses)))->toBe(STOPPED);
});

it('stores the batches of environments that take turns exactly once wherever the drainer is killed', function (): void {
    killAtEveryChange(
        // Three drain batches. All of one day, because each insert makes a part for every day.
        prepare: function (): array {
            $busy = (string) Str::uuid();

            foreach (range(1, 9) as $number) {
                $this->acceptBatch(gzencode(requestRecord(['duration' => 10 ** $number])), $busy, sprintf('00000000-%04x-7000-8000-000000000000', $number));
            }

            $calm = (string) Str::uuid();
            $this->acceptBatch(gzencode(requestRecord(['duration' => 1])), $calm);
            $this->acceptBatch(gzencode(requestRecord(['duration' => 10])), $calm);

            return [$busy, $calm];
        },
        assert: function (array $environmentUuids, string $when): void {
            [$busy, $calm] = $environmentUuids;

            expect($this->storedFigures([$busy]))->toBe([
                'rows' => 9, 'duration' => 1_111_111_110, 'summarised_rows' => 9, 'summarised_duration' => 1_111_111_110,
                'received' => 9, 'receipts' => 9,
            ], $when)
                ->and($this->storedFigures([$calm]))->toBe([
                    'rows' => 2, 'duration' => 11, 'summarised_rows' => 2, 'summarised_duration' => 11, 'received' => 2, 'receipts' => 2,
                ], $when)
                ->and([...$this->spoolFiles('*'), ...$this->spoolFiles('quarantine/records')])->toBe([], $when);
        },
    );
});

it('gives an environment its turn beside five with a longer backlog, wherever the drainer is killed', function (): void {
    $sequences = [];

    killAtEveryChange(
        // Four drain batches.
        prepare: function (): array {
            $batches = [];

            foreach (['a', 'b', 'c', 'd', 'e', 'calm'] as $position => $name) {
                $environmentUuid = (string) Str::uuid();

                foreach (range(1, $name === 'calm' ? 1 : 3) as $number) {
                    $batch = $this->acceptBatch(
                        gzencode(requestRecord(['duration' => 10 ** $number])), $environmentUuid, sprintf('00000000-%04x-7000-8000-000000000000', $number),
                    );
                    // The calm one arrived last.
                    touch($this->spoolPath('incoming/'.implode('_', $batch).'.gz'), 1_000 * $number + $position + ($name === 'calm' ? 9_000 : 0));
                }

                $batches[$name] = $environmentUuid;
            }

            return $batches;
        },
        assert: function (array $environmentUuids, string $when) use (&$sequences): void {
            $calm = $environmentUuids['calm'];
            $busy = array_values(array_diff($environmentUuids, [$calm]));

            expect($this->storedFigures($busy))->toBe([
                'rows' => 15, 'duration' => 5_550, 'summarised_rows' => 15, 'summarised_duration' => 5_550, 'received' => 15, 'receipts' => 15,
            ], $when)
                ->and($this->storedFigures([$calm]))->toBe([
                    'rows' => 1, 'duration' => 10, 'summarised_rows' => 1, 'summarised_duration' => 10, 'received' => 1, 'receipts' => 1,
                ], $when)
                ->and([...$this->spoolFiles('*'), ...$this->spoolFiles('quarantine/records')])->toBe([], $when);

            // The batches of one claim have the same time.
            $claims = [];

            foreach ($this->clickHouseRows(
                "SELECT toString(environment_uuid) AS environment, toString(batch_id) AS batch, toString(received_at) AS claim FROM ingest_receipts
                WHERE environment_uuid IN ('".implode("', '", $environmentUuids)."') ORDER BY received_at, environment, batch",
            ) as $row) {
                $claims[$row['claim']][] = array_search($row['environment'], $environmentUuids, true).(int) substr($row['batch'], 9, 4);
            }

            $claims = array_map(function (array $names): string {
                sort($names);

                return implode(' ', $names);
            }, array_values($claims));

            $sequences[implode(', ', $claims)] = true;
        },
    );

    // The next drainer does not know whose turn it was. So after a kill the calm one waits one claim longer at most.
    expect(array_keys($sequences))->toEqualCanonicalizing([
        'a1 b1 c1 d1 e1, a2 b2 c2 calm1 d2, a3 b3 c3 d3 e2, e3',
        'a1 b1 c1 d1 e1, a2 b2 c2 d2 e2, a3 b3 c3 calm1 d3, e3',
    ]);
});

it('stores a batch of every type exactly once wherever the drainer is killed', function (): void {
    killAtEveryChange(
        prepare: fn (): array => $this->acceptBatch(gzencode(implode("\n", [
            trim(gzdecode(recentBatch('chunk-all-types.ndjson', 'chunk-background.ndjson'))),
            requestRecord(), 'broken', '{"v":1,"type":"unknown"}',
        ]))),
        assert: function (array $batch, string $when): void {
            expect($this->everythingStored($batch[0]))->toBe([
                'rows' => [
                    'cache_events' => 1, 'command_events' => 2, 'exception_events' => 2, 'job_attempt_events' => 3,
                    'log_events' => 3, 'mail_events' => 2, 'notification_events' => 1, 'outgoing_request_events' => 2,
                    'query_events' => 1, 'queued_job_events' => 1, 'request_events' => 2, 'scheduled_task_events' => 3,
                    'user_details' => 1,
                ],
                'summarised' => [
                    'cache_event' => 1, 'command' => 2, 'exception' => 2, 'job' => 4, 'log' => 3, 'mail' => 2,
                    'notification' => 1, 'outgoing_request' => 2, 'query' => 1, 'request' => 2, 'scheduled_task' => 3,
                    'user' => 3,
                ],
                'received' => 24,
                'receipts' => 1,
            ], $when)
                ->and(array_column(iterator_to_array(app(SetAsideFile::class)->entries(
                    $this->spoolPath('quarantine/records/'.implode('_', $batch).'.set-aside'),
                )), 'line'))->toBe([25, 26], $when)
                ->and($this->spoolFiles('*'))->toBe([], $when);
        },
    );
});

it('replays a batch exactly once that was refused after some of its tables were stored', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", [
        eventRecord('log'), eventRecord('exception', ['trace_id' => '7']), eventRecord('query'), eventRecord('request'),
        eventRecord('user'),
    ])));
    $this->refuseRows('exception_events', "trace_id = '7'");

    $this->artisan('laradar:drain --once')->assertSuccessful();

    [$sealed] = $this->spoolFiles('quarantine');

    expect(array_values(preg_grep('/\.stored$/', $this->spoolFiles("quarantine/{$sealed}"))))
        ->toBe(['query_events.stored', 'request_events.stored'])
        ->and($this->everythingStored($environmentUuid))
        ->toMatchArray(['rows' => ['exception_events' => 1, 'query_events' => 1, 'request_events' => 1], 'receipts' => 0]);

    $this->acceptAllRows();
    $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->everythingStored($environmentUuid))->toBe([
        'rows' => ['exception_events' => 1, 'log_events' => 1, 'query_events' => 1, 'request_events' => 1, 'user_details' => 1],
        'summarised' => ['exception' => 1, 'log' => 1, 'query' => 1, 'request' => 1, 'user' => 2],
        'received' => 5,
        'receipts' => 1,
    ])->and($this->spoolFiles('*'))->toBe([]);
});

it('repairs a batch wherever it is killed', function (bool $isStored, string $table, string $source, bool $hasDuration, Closure $record): void {
    killAtEveryChange(
        prepare: function () use ($isStored, $table, $record): string {
            [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", [$record(0, 1), $record(1, 10)])));
            $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());

            if ($isStored) {
                app(ClickHouse::class)->insert($table, $this->batchRows($sealed, $table), basename($sealed).":{$table}");
                $this->loseSummary($environmentUuid);
            } else {
                $this->rememberToken($sealed, $table);
            }

            return $environmentUuid;
        },
        assert: function (string $environmentUuid, string $when) use ($table, $source, $hasDuration): void {
            expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toBe([
                'rows' => 2, 'duration' => 11, 'summarised_rows' => 2, 'summarised_duration' => 11, 'received' => 2, 'receipts' => 1,
            ], $when)->and($this->spoolFiles('*'))->toBe([], $when);
        },
    );
})->with(['whose token is known without its rows' => false, 'whose events have no summary' => true])
    ->with('recorded events with and without a duration');

it('makes every source again in every hour that was deleted, wherever the repair is killed', function (): void {
    $at = fn (int $hour, int $second): array => [
        'timestamp' => (int) now()->subDay()->startOfDay()->addHours($hour)->addSeconds($second)->getPreciseTimestamp(6), 'user' => '7',
    ];

    killAtEveryChange(
        prepare: function () use ($at): string {
            // Stored by a batch of its own, in both hours.
            [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", [
                eventRecord('request', $at(10, 1)), eventRecord('request', $at(11, 1)),
                eventRecord('exception', $at(10, 2)), eventRecord('exception', $at(11, 2)),
            ])));
            $this->artisan('laradar:drain --once')->assertSuccessful();

            // Each table in another hour, and both in the source "user".
            $this->acceptBatch(gzencode(eventRecord('request', $at(10, 3))."\n".eventRecord('exception', $at(11, 4))), $environmentUuid);
            $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());
            $this->rememberToken($sealed, 'request_events');
            $this->rememberToken($sealed, 'exception_events');

            return $environmentUuid;
        },
        assert: function (string $environmentUuid, string $when): void {
            $summary = $this->clickHouseRows(<<<SQL
                SELECT source, outcome, toHour(bucket) AS hour, toUInt32(sum(events)) AS number
                FROM event_rollups WHERE environment_uuid = '{$environmentUuid}' GROUP BY source, outcome, hour ORDER BY source, outcome, hour
                SQL);
            $handled = $summary[0]['outcome'] ?? '';

            expect(array_map(array_values(...), $summary))->toBe([
                ['exception', $handled, 10, 1], ['exception', $handled, 11, 2],
                ['request', $summary[2]['outcome'] ?? '', 10, 2], ['request', $summary[2]['outcome'] ?? '', 11, 1],
                ['user', 'exception', 10, 1], ['user', 'exception', 11, 2], ['user', 'request', 10, 2], ['user', 'request', 11, 1],
            ], $when)
                ->and($this->everythingStored($environmentUuid))
                ->toMatchArray(['rows' => ['exception_events' => 3, 'request_events' => 3], 'received' => 6, 'receipts' => 2], $when)
                ->and($this->spoolFiles('*'))->toBe([], $when);
        },
    );
});

it('makes the summary of a refused batch right wherever it is killed, and then stores the batch exactly once', function (bool $storesThem): void {
    killAtEveryChange(
        prepare: function () use ($storesThem): array {
            $this->acceptAllRows();
            [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", [
                eventRecord('request'), eventRecord('query', ['trace_id' => '7']), eventRecord('log'),
            ])));
            $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());
            app(ClickHouse::class)->insert('request_events', $this->batchRows($sealed, 'request_events'), basename($sealed).':request_events');
            $this->loseSummary($environmentUuid);
            $this->refuseRows('query_events', "trace_id = '7'", storesThem: $storesThem);

            return [$environmentUuid, basename($sealed), $this->spoolFiles('sealed/'.basename($sealed))];
        },
        assert: function (array $prepared, string $when) use ($storesThem): void {
            [$environmentUuid, $sealed, $files] = $prepared;

            $stored = $this->everythingStored($environmentUuid);
            $isQuarantined = $this->spoolFiles('quarantine') === [$sealed];

            // A drainer that finds the refused rows stores the rest as well, if the one before it was killed in the repair.
            expect($isQuarantined || $storesThem)->toBeTrue($when);

            if ($isQuarantined) {
                expect($stored)->toBe([
                    'rows' => [...$storesThem ? ['query_events' => 1] : [], 'request_events' => 1],
                    'summarised' => [...$storesThem ? ['query' => 1] : [], 'request' => 1, 'user' => 1],
                    'received' => 0,
                    'receipts' => 0,
                ], $when)->and($this->spoolFiles("quarantine/{$sealed}"))->toBe($files, $when);
            }

            $this->acceptAllRows();
            $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
            $this->artisan('laradar:drain --once')->assertSuccessful();

            expect($this->everythingStored($environmentUuid))->toBe([
                'rows' => ['log_events' => 1, 'query_events' => 1, 'request_events' => 1],
                'summarised' => ['log' => 1, 'query' => 1, 'request' => 1, 'user' => 1],
                'received' => 3,
                'receipts' => 1,
            ], $when)->and($this->spoolFiles('*'))->toBe([], $when);
        },
    );
})->with(['before any row is stored' => false, 'by a view' => true]);

it('quarantines a refused batch wherever the drainer is killed', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    killAtEveryChange(
        prepare: function () use ($table, $record): array {
            // A drainer that finds the rows would store the rest as well, whatever the one before it was told.
            $this->refuseRows($table, "trace_id = '7'", storesThem: false);
            $refused = $this->acceptBatch(gzencode(implode("\n", [$record(0, 7), $record(1, 10), 'broken'])));
            $sealed = basename(app(Spool::class)->seal(app(Spool::class)->waiting()));
            $next = $this->acceptBatch(gzencode($record(0, 100)));

            return [$refused, $sealed, $next];
        },
        assert: function (array $prepared, string $when) use ($table, $source, $hasDuration): void {
            [$refused, $sealed, $next] = $prepared;
            $name = implode('_', $refused);

            expect($this->spoolFiles('quarantine'))->toBe([$sealed], $when)
                ->and($this->spoolFiles("quarantine/{$sealed}"))->toBe(["{$name}.gz", "{$name}.set-aside"], $when)
                ->and($this->storedFigures([$refused[0]], $table, $source, $hasDuration)['receipts'])->toBe(0, $when)
                ->and($this->storedFigures([$next[0]], $table, $source, $hasDuration))->toBe([
                    'rows' => 1, 'duration' => 100, 'summarised_rows' => 1, 'summarised_duration' => 100, 'received' => 1, 'receipts' => 1,
                ], $when);

            $this->acceptAllRows();
            $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
            $this->artisan('laradar:drain --once')->assertSuccessful();

            expect($this->storedFigures([$refused[0]], $table, $source, $hasDuration))->toBe([
                'rows' => 2, 'duration' => 17, 'summarised_rows' => 2, 'summarised_duration' => 17, 'received' => 2, 'receipts' => 1,
            ], $when)
                ->and($this->spoolFiles('quarantine/records'))->toContain("{$name}.set-aside")
                ->and($this->spoolFiles('*'))->toBe([], $when);
        },
    );
})->with('recorded events');

/**
 * Checks what a replay stored: each of these environments has one batch. A request that is repeated may add a
 * receipt without events for a file that still cannot be read, so receipts are not counted.
 */
function expectReplayed(array $environmentUuids, int $rows, int $duration, string $table, string $source, bool $hasDuration, string $when): void
{
    expect(Arr::except(test()->storedFigures($environmentUuids, $table, $source, $hasDuration), 'receipts'))->toBe([
        'rows' => $rows, 'duration' => $duration, 'summarised_rows' => $rows, 'summarised_duration' => $duration, 'received' => $rows,
    ], $when)->and(test()->spoolFiles('*'))->toBe([], $when);
}

it('stores everything in quarantine exactly once wherever a replay is killed', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    killAtEveryChange(
        // Eight files, which make two drain batches. All of one day, because each insert makes a part for every day.
        prepare: function () use ($record): array {
            File::cleanDirectory($this->spoolPath('quarantine/records'));
            [$whole] = $this->acceptBatch(gzencode($record(0, 1)."\n".$record(0, 10)));
            $spool = app(Spool::class);
            $spool->quarantine($spool->seal($spool->waiting()));

            $setAside = array_map(fn (): array => $this->setAsideRecords([[4, $record(0, 100)]]), range(1, 5));
            $setAside[] = $unreadable = $this->setAsideRecords([[2, 'broken'], [6, $record(0, 5_000)]]);
            // Both were set aside whole. This release can read one of them, and still too little of the other.
            $setAside[] = $this->setAsideRecords([[0, gzencode($record(0, 20_000)."\n".$record(0, 30_000))]]);
            $setAside[] = $tooMuch = $this->setAsideRecords([[0, gzencode($record(0, 1_000_000).str_repeat("\nx", 20_000))]]);
            $spool->requestReplay();

            return [
                $whole, array_column($setAside, 0), $unreadable, $tooMuch,
                file_get_contents($this->spoolPath('quarantine/records/'.implode('_', $tooMuch).'.set-aside')),
            ];
        },
        assert: function (array $prepared, string $when) use ($table, $source, $hasDuration): void {
            [$whole, $setAside, $unreadable, $tooMuch, $tooMuchContent] = $prepared;

            expectReplayed([$whole], 2, 11, $table, $source, $hasDuration, $when);
            expectReplayed($setAside, 8, 55_500, $table, $source, $hasDuration, $when);

            $left = implode('_', $unreadable).'.set-aside';
            $leftWhole = implode('_', $tooMuch).'.set-aside';

            expect($this->spoolFiles('quarantine/records'))->toEqualCanonicalizing([$left, $leftWhole], $when)
                ->and(file_get_contents($this->spoolPath("quarantine/records/{$leftWhole}")) === $tooMuchContent)->toBeTrue($when)
                ->and(iterator_to_array(app(SetAsideFile::class)->entries($this->spoolPath("quarantine/records/{$left}"))))
                ->toBe([['line' => 2, 'reason' => 'The line is not a JSON object.', 'data' => 'broken']], $when);
        },
    );
})->with('recorded events');

it('takes back what a killed drainer had claimed wherever it is killed again', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    killAtEveryChange(
        prepare: function () use ($record): array {
            [$claimed] = $this->acceptBatch(gzencode($record(0, 1)));
            [$file] = $this->spoolFiles('incoming');
            rename($this->spoolPath("incoming/{$file}"), $this->spoolPath("sealing/{$file}"));

            $gathered = [$this->setAsideRecords([[1, $record(0, 10)]]), $this->setAsideRecords([[8, $record(1, 100)]])];
            mkdir($directory = $this->spoolPath('replaying/'.Str::uuid7()));

            foreach ($gathered as $batch) {
                $name = implode('_', $batch);
                rename($this->spoolPath("quarantine/records/{$name}.set-aside"), "{$directory}/{$name}.replay");
            }

            app(Spool::class)->requestReplay();

            return [$claimed, array_column($gathered, 0)];
        },
        assert: function (array $prepared, string $when) use ($table, $source, $hasDuration): void {
            [$claimed, $gathered] = $prepared;

            expectReplayed([$claimed], 1, 1, $table, $source, $hasDuration, $when);
            expectReplayed($gathered, 2, 110, $table, $source, $hasDuration, $when);
            expect($this->spoolFiles('quarantine/records'))->toBe([], $when);
        },
    );
})->with('recorded events');

it('takes a request again whose command was killed', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    killAtEveryChange(
        prepare: fn (): string => $this->setAsideRecords([[1, $record(0, 1)]])[0],
        assert: function (string $environmentUuid, string $when) use ($table, $source, $hasDuration): void {
            expectReplayed([$environmentUuid], 1, 1, $table, $source, $hasDuration, $when);
            expect(array_diff(scandir($this->spoolPath('replaying')), ['.', '..']))->toBe([], $when);
        },
        command: 'laradar:drain --retry-quarantined',
    );
})->with('recorded events');

it('keeps an earlier decision even if it can now read those records', function (string $table, string $source, bool $hasDuration, Closure $record, bool $isInserted, bool $isMarked): void {
    $lines = [$record(0, 1), $record(1, 10), $record(2, 100)];
    [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", $lines)));
    $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());
    [$file] = app(Spool::class)->sources($sealed);

    // As an older version left it, which could not read the second line.
    $entry = ['line' => 2, 'reason' => 'Unknown to the older version.', 'data' => $lines[1]];
    app(Spool::class)->decide($file, [$entry]);

    if ($isInserted) {
        $rows = array_map(
            fn (string $line): array => decodedRow($line, $environmentUuid),
            [$lines[0], $lines[2]],
        );
        // With another token, the rows would be stored twice if the marker were ignored.
        app(ClickHouse::class)->insert($table, $rows, ($isMarked ? Str::uuid7() : basename($sealed)).":{$table}");
    }

    if ($isMarked) {
        app(Spool::class)->markStored($sealed, $table);
    }

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toBe([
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

it('finishes a batch that an older release began, and stores what that release did not know when it is replayed', function (bool $isMarked): void {
    $request = eventRecord('request', ['user' => '']);
    $unknown = [eventRecord('query'), eventRecord('queued_job'), eventRecord('scheduled_task')];
    [$environmentUuid, $batchId] = $this->acceptBatch(gzencode(implode("\n", [$request, ...$unknown])));
    $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());
    [$file] = app(Spool::class)->sources($sealed);

    app(Spool::class)->decide($file, array_map(fn (int $index): array => [
        'line' => $index + 2, 'reason' => 'The record has an unknown version or type.', 'data' => $unknown[$index],
    ], array_keys($unknown)));
    app(ClickHouse::class)->insert(
        'request_events',
        [Arr::except(decodedRow($request, $environmentUuid), 'user')],
        // With another token, the request would be stored twice if the marker were ignored.
        ($isMarked ? Str::uuid7() : basename($sealed)).':request_events',
    );

    if ($isMarked) {
        app(Spool::class)->markStored($sealed, 'request_events');
    }

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->everythingStored($environmentUuid))->toBe([
        'rows' => ['request_events' => 1], 'summarised' => ['request' => 1], 'received' => 1, 'receipts' => 1,
    ])
        ->and($this->spoolFiles('quarantine/records'))->toBe(["{$environmentUuid}_{$batchId}.set-aside"])
        ->and($this->spoolFiles('*'))->toBe([]);

    $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->everythingStored($environmentUuid))->toBe([
        'rows' => ['query_events' => 1, 'queued_job_events' => 1, 'request_events' => 1, 'scheduled_task_events' => 1],
        'summarised' => ['job' => 1, 'query' => 1, 'request' => 1, 'scheduled_task' => 1],
        'received' => 4,
        'receipts' => 2,
    ])->and([...$this->spoolFiles('*'), ...$this->spoolFiles('quarantine/records')])->toBe([]);
})->with(['after the marker' => true, 'between the insert and its marker' => false]);

it('drains what an older release sealed, also a request whose user that release ignored', function (mixed $user): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", [
        requestRecord(['user' => $user]), requestRecord(['user' => '7']), 'broken',
    ])));
    $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());
    [$file] = app(Spool::class)->sources($sealed);
    app(Spool::class)->decide($file, [['line' => 3, 'reason' => 'The line is not a JSON object.', 'data' => 'broken']]);

    $this->artisan('laradar:drain --once')->assertSuccessful();

    expect($this->everythingStored($environmentUuid))->toBe([
        'rows' => ['request_events' => 2], 'summarised' => ['request' => 2, 'user' => 1], 'received' => 2, 'receipts' => 1,
    ])->and($this->spoolFiles('*'))->toBe([]);
})->with(['an object' => [['id' => 7]], 'a list' => [[7]], 'a boolean' => [true]]);

/**
 * ClickHouse remembers the last 1,000 insert blocks of each table, and counts one for every daily partition of an insert. So
 * it no longer knows a batch that is replayed after 1,000 newer ones.
 *
 * Only for one table with a duration and one without: a thousand partitions take much of a small server's memory for
 * minutes, and the tests of the tables compare the setting of each.
 */
it('recognises a replayed insert also after 1,000 newer blocks have reached its table', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    $line = $record(0, 7);
    [$environmentUuid] = $this->acceptBatch(gzencode($line));
    $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());
    $quarantined = $this->spoolPath('quarantine/'.basename($sealed));
    // Stored, but the drainer was killed before its marker. Then an operator moved it by hand.
    app(ClickHouse::class)->insert($table, [decodedRow($line, $environmentUuid)], basename($sealed).":{$table}");
    File::copyDirectory($sealed, $this->spoolPath('copy'));
    rename($sealed, $quarantined);

    $other = decodedRow($line, (string) Str::uuid());
    $addBlocks = function (int $firstDay, int $lastDay) use ($table, $other): void {
        app(ClickHouse::class)->insert($table, array_map(
            fn (int $day): array => [...$other, 'timestamp' => now()->addDays($day)->format('Y-m-d H:i:s.u')],
            range($firstDay, $lastDay),
        ), Str::uuid7().":{$table}");
        // A deletion works on every part, so a thousand of them would take a minute. The summary of the batch is made again.
        $this->emptyTables('event_rollups');
    };
    $replay = function (): void {
        $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
        $this->artisan('laradar:drain --once')->assertSuccessful();
    };

    try {
        $addBlocks(1, 999);
        $replay();

        expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toBe([
            'rows' => 1, 'duration' => 7, 'summarised_rows' => 1, 'summarised_duration' => 7, 'received' => 1, 'receipts' => 1,
        ], 'after 999');

        // The same batch again, one block later. Both in one test, because so many parts take much of a small
        // server's memory for minutes.
        $addBlocks(1_000, 1_000);
        rename($this->spoolPath('copy'), $quarantined);
        $replay();

        expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toBe([
            'rows' => 1, 'duration' => 7, 'summarised_rows' => 1, 'summarised_duration' => 7, 'received' => 1, 'receipts' => 1,
        ], 'after 1,000');
    } finally {
        $this->emptyTables($table, 'event_rollups');
    }

    expect($this->clickHouseRows(
        "SELECT name FROM system.parts WHERE database = currentDatabase() AND table IN ('{$table}', 'event_rollups') AND active",
    ))->toBe([]);
})->with('recorded events with and without a duration');

it('recognises a replayed insert in the summary too, although several tables write to it', function (): void {
    $line = eventRecord('request', ['user' => '1207']);
    [$environmentUuid] = $this->acceptBatch(gzencode($line));
    $sealed = app(Spool::class)->seal(app(Spool::class)->waiting());
    // Stored, but the drainer was killed before its marker. Then an operator moved it by hand.
    app(ClickHouse::class)->insert('request_events', [decodedRow($line, $environmentUuid)], basename($sealed).':request_events');
    rename($sealed, $this->spoolPath('quarantine/'.basename($sealed)));

    try {
        // Each adds a block for every day to its own table, and together four for every day to the summary: more than
        // the 1,000 that the other tables remember.
        foreach (['request' => 'request_events', 'query' => 'query_events', 'cache_event' => 'cache_events'] as $type => $table) {
            $other = decodedRow(eventRecord($type), (string) Str::uuid());
            app(ClickHouse::class)->insert($table, array_map(
                fn (int $day): array => [...$other, 'timestamp' => now()->addDays($day)->format('Y-m-d H:i:s.u')],
                range(1, 300),
            ), Str::uuid7().":{$table}");
        }

        $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
        $this->artisan('laradar:drain --once')->assertSuccessful();

        expect($this->everythingStored($environmentUuid))->toBe([
            'rows' => ['request_events' => 1],
            'summarised' => ['request' => 1, 'user' => 1],
            'received' => 1,
            'receipts' => 1,
        ]);
    } finally {
        $this->emptyTables('request_events', 'query_events', 'cache_events', 'event_rollups');
    }
});
