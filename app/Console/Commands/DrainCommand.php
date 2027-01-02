<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\DrainSealedBatchAction;
use App\Actions\Ingest\FindMissingTablesAction;
use App\Actions\Ingest\SealNextBatchAction;
use App\DTOs\Ingest\RepairPausesDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\UnrecognisedRowsException;
use App\Services\Spool\InsufficientSpaceException;
use App\Services\Spool\Spool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/**
 * Nothing here may touch PostgreSQL, and that includes the cache: accepted events must reach ClickHouse
 * while it is down.
 */
#[Signature('laradar:drain
    {--once : Stop when the spool is empty or at the first error}
    {--retry-quarantined : Ask the running drainer to store everything in quarantine again, and stop}')]
#[Description('Store accepted batches in ClickHouse. Exits every hour, so run it under a supervisor')]
final class DrainCommand extends Command
{
    private const int PAUSE_SECONDS = 1;

    private const int RETRY_SECONDS = 5;

    private const int CHECK_SECONDS = 60;

    private const int REPEAT_SECONDS = 60;

    private const int ANSWERS = 2;

    /** The sealed directory being drained, for the log. */
    private ?string $sealed = null;

    private bool $isStopping = false;

    /**
     * The directories that this process sealed under a new id and has not tried yet. Of every other one some rows may be
     * stored, or a token may be known without its rows.
     *
     * @var list<string>
     */
    private array $untried = [];

    /** How often in a row ClickHouse has said that no statement of the drainer is running. */
    private int $answers = 0;

    /** How often in a row it has been waited for a deletion. */
    private int $waits = 0;

    public function handle(
        Spool $spool,
        FindMissingTablesAction $findMissingTables,
        ApplyRetentionAction $applyRetention,
        SealNextBatchAction $seal,
        DrainSealedBatchAction $drain,
        ClickHouse $clickHouse,
        RepairPausesDto $pauses,
    ): int {
        if ($this->option('retry-quarantined')) {
            $spool->requestReplay();
            $this->info('Requested. The running drainer acts on it between two batches.');

            return self::SUCCESS;
        }

        $this->isStopping = false;
        $this->untried = [];
        $this->answers = 0;
        $this->waits = 0;

        // As the first process of a container it would otherwise ignore both, and be killed after the grace period.
        $this->trap([SIGTERM, SIGINT], function (): void {
            $this->isStopping = true;
        });

        $lock = null;

        try {
            $lock = $spool->lock();

            if ($lock === null) {
                $this->error('Another drainer is already running on this spool.');

                return self::FAILURE;
            }

            $spool->recover();

            return $this->drainUntilTimeIsUp($spool, $findMissingTables, $applyRetention, $seal, $drain, $clickHouse, $pauses);
        } catch (Throwable $exception) {
            // A disk step or our own code failed. Nothing that depends on it may run, so the process ends, and
            // its supervisor starts it again from what is on disk.
            $this->logFailure('Stopped draining. Nothing is lost: the next start continues with the same batch.', $exception);

            return self::FAILURE;
        } finally {
            if ($lock !== null) {
                fclose($lock);
            }
        }
    }

    private function drainUntilTimeIsUp(
        Spool $spool,
        FindMissingTablesAction $findMissingTables,
        ApplyRetentionAction $applyRetention,
        SealNextBatchAction $seal,
        DrainSealedBatchAction $drain,
        ClickHouse $clickHouse,
        RepairPausesDto $pauses,
    ): int {
        $stopAt = now()->addHour();
        $checkAt = now();
        $isPrepared = false;
        $repeatFullAt = null;

        // The only place that may ask for a signal: a drain batch that is begun is always finished first, so stopping
        // changes nothing in the order of its steps.
        while (! $this->isStopping && now()->lessThan($stopAt)) {
            $this->sealed = null;
            $missing = [];

            try {
                // In here, so that an unreachable or unmigrated ClickHouse is waited for like any other time.
                // Only between two drain batches, and before one that failed is tried again: ClickHouse says nothing about a lost
                // view, whose events would be stored and never counted. While something is missing, every attempt asks.
                if (now()->greaterThanOrEqualTo($checkAt)) {
                    $missing = $findMissingTables();

                    if ($missing !== []) {
                        // A table that is made again starts with the retention of its migration.
                        $isPrepared = false;

                        throw new ClickHouseException('Tables or views are missing.', 0, null);
                    }

                    $checkAt = now()->addSeconds(self::CHECK_SECONDS);
                }

                if (! $isPrepared) {
                    $applyRetention();
                    $this->requireRights($clickHouse);
                    $isPrepared = true;
                }

                // Finish what is sealed before taking more: until then its batches have no receipts, and a
                // resend of one would be stored again.
                $this->sealed = $spool->nextSealed() ?? $this->sealNext($spool, $seal);

                if ($this->sealed !== null) {
                    $isFirstAttempt = in_array($this->sealed, $this->untried, true);
                    $this->untried = array_values(array_diff($this->untried, [$this->sealed]));

                    // Every wait of a repair comes back to the condition of this loop, which obeys a signal.
                    if (! $isFirstAttempt && $this->answers < self::ANSWERS) {
                        $unfinished = $clickHouse->unfinishedStatements();
                        $this->answers = $unfinished === [] ? $this->answers + 1 : 0;

                        if ($unfinished !== [] && ! $this->waitFor($unfinished, $clickHouse, $pauses)) {
                            return self::FAILURE;
                        }

                        if ($this->answers === 1) {
                            $this->pause($pauses->betweenAnswers);
                        }

                        continue;
                    }

                    $pause = $drain($this->sealed, $isFirstAttempt);

                    if ($pause !== null) {
                        if ($pause->unfinished === []) {
                            $this->answers = 0;
                        } elseif (! $this->waitFor($pause->unfinished, $clickHouse, $pauses)) {
                            return self::FAILURE;
                        }

                        continue;
                    }

                    $this->waits = 0;
                }

                $repeatFullAt = null;
            } catch (InsufficientSpaceException) {
                if ($repeatFullAt === null || now()->greaterThanOrEqualTo($repeatFullAt)) {
                    Log::error(
                        'The disk of the spool is almost full, so nothing more is stored. Nothing is lost: accepted events wait. Free '
                            .'space on that disk. What is in quarantine may take it: see "Purging quarantine" in the guide.',
                        ['needed_bytes' => Spool::RESERVE_BYTES],
                    );
                    $repeatFullAt = now()->addSeconds(self::REPEAT_SECONDS);
                }

                if ($this->option('once')) {
                    return self::FAILURE;
                }

                Sleep::for(self::RETRY_SECONDS)->seconds();

                continue;
            } catch (UnrecognisedRowsException $exception) {
                // A retry would add another copy, now and at every start.
                $spool->quarantine((string) $this->sealed);
                Log::error(
                    'Rows of a drain batch are not recognised after they were stored. This is a fault of Laradar. The batch is in '
                        .'quarantine, unchanged: see "A stuck batch" in the guide before you replay it.',
                    ['drain_batch' => basename((string) $this->sealed), 'table' => $exception->table, 'day' => $exception->day],
                );

                continue;
            } catch (ClickHouseException $exception) {
                // What it was sent may still be running. So whatever asked and failed, the next attempt looks at everything again.
                $drain->forgetDeletion();
                $this->answers = 0;
                $this->waits = 0;

                if ($this->sealed !== null && $exception->isBadData()) {
                    // A retry would be refused again, and everything behind this drain batch would wait for it.
                    $spool->quarantine($this->sealed);
                    $this->logFailure('ClickHouse refused the data of a drain batch. It is in quarantine, unchanged.', $exception);

                    continue;
                }

                if ($missing === []) {
                    $this->logFailure('Could not drain the spool. Nothing is lost: the same batch is tried again.', $exception);
                } else {
                    Log::error(
                        'ClickHouse lacks tables or views of Laradar. Nothing is lost: accepted events wait. If migrate does not '
                            .'create them, see the steps for missing tables under "Restoring" in the guide.',
                        ['missing' => $missing],
                    );
                }

                if ($this->option('once')) {
                    return self::FAILURE;
                }

                Sleep::for(self::RETRY_SECONDS)->seconds();

                continue;
            }

            if ($this->option('once')) {
                if ($this->sealed === null) {
                    return self::SUCCESS;
                }

                continue;
            }

            // A pause gathers more batches into each insert, which keeps the number of parts low.
            if ($this->sealed === null || count($spool->waiting()) < SealNextBatchAction::BATCHES) {
                Sleep::for(self::PAUSE_SECONDS)->seconds();
            }
        }

        return self::SUCCESS;
    }

    /**
     * Seals what was asked to be replayed, or else what waits. Both can write as much to quarantine, so both need the room
     * for it. Without it a request stays, and is acted on later.
     *
     * @return string|null the sealed directory to drain, or null when there is nothing to do
     *
     * @throws InsufficientSpaceException when there is something to do. Nothing has been moved or deleted then
     */
    private function sealNext(Spool $spool, SealNextBatchAction $seal): ?string
    {
        $isReplayRequested = $spool->isReplayRequested();

        if (! $spool->hasRoomToDrain()) {
            if (! $isReplayRequested && $spool->waiting() === []) {
                return null;
            }

            throw new InsufficientSpaceException('Too little free space to drain.');
        }

        if ($isReplayRequested) {
            $this->untried = $spool->replayQuarantined();
        }

        $sealed = $spool->nextSealed();

        if ($sealed === null) {
            $sealed = $seal();

            if ($sealed !== null) {
                $this->untried = [$sealed];
            }
        }

        return $sealed;
    }

    /**
     * Says at the start, and not only after a failure, that this user of ClickHouse cannot see what is running. New batches
     * are stored without it. One that failed has to wait.
     *
     * @throws ClickHouseException for any other reason
     */
    private function requireRights(ClickHouse $clickHouse): void
    {
        try {
            $clickHouse->unfinishedStatements();
        } catch (ClickHouseException $exception) {
            if (! $exception->isDenied()) {
                throw $exception;
            }

            Log::error(
                'The ClickHouse user of Laradar may not read system.processes or system.mutations. New batches are stored, but '
                    .'after a failed insert everything waits until it may.',
                ['code' => $exception->getCode(), 'error' => $exception->errorName],
            );
        }
    }

    /**
     * Waits for what ClickHouse is still doing. There is no limit: going on meanwhile could store or count twice.
     *
     * A statement is asked about once more first, because ClickHouse lists one for some milliseconds after it has ended, such as
     * the last one of a drainer that was killed. What it did can come to light later still, so after any statement it takes
     * two new answers that nothing is running.
     *
     * @param  non-empty-list<array<string, string|float>>  $unfinished  the statements before the deletions
     * @return bool false when this run has to end instead, because a single one does not wait for statements
     *
     * @throws ClickHouseException
     */
    private function waitFor(array $unfinished, ClickHouse $clickHouse, RepairPausesDto $pauses): bool
    {
        if (isset($unfinished[0]['query_id'])) {
            $this->answers = 0;
            $this->pause($pauses->beforeAskingAgain);
            $unfinished = $clickHouse->unfinishedStatements();

            if ($unfinished === []) {
                return true;
            }
        }

        $isStatement = isset($unfinished[0]['query_id']);
        // Most deletions take seconds, so it asks soon at first.
        $seconds = $isStatement
            ? self::RETRY_SECONDS
            : $pauses->whileDeleting[min($this->waits++, count($pauses->whileDeleting) - 1)];

        if ($seconds >= self::RETRY_SECONDS) {
            Log::warning(
                'ClickHouse still works on an earlier statement, or on a deletion from the summary, and the drainer waits for it. '
                    .'Nothing is lost. If it does not end, see "A stuck batch" in the guide.',
                ['drain_batch' => basename((string) $this->sealed), ...$unfinished[0]],
            );
        }

        if ($isStatement && $this->option('once')) {
            return false;
        }

        $this->pause($seconds);

        return true;
    }

    private function pause(float $seconds): void
    {
        if ($seconds > 0) {
            Sleep::for((int) round($seconds * 1_000))->milliseconds();
        }
    }

    /**
     * Never logs the exception itself: its message or trace could hold the monitored application's data. Our
     * own code throws plain RuntimeExceptions, whose messages are written to hold none.
     */
    private function logFailure(string $message, Throwable $exception): void
    {
        $context = [
            'drain_batch' => $this->sealed === null ? null : basename($this->sealed),
            'exception' => $exception::class,
        ];

        if ($exception instanceof ClickHouseException) {
            $context += ['code' => $exception->getCode(), 'error' => $exception->errorName];
        } elseif ($exception::class === RuntimeException::class) {
            $context += ['message' => $exception->getMessage()];
        }

        Log::error($message, $context);
    }
}
