<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\DrainSealedBatchAction;
use App\Actions\Ingest\FindMissingTablesAction;
use App\Actions\Ingest\SealNextBatchAction;
use App\Services\ClickHouse\ClickHouseException;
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

    /** The sealed directory being drained, for the log. */
    private ?string $sealed = null;

    private bool $isStopping = false;

    public function handle(Spool $spool, FindMissingTablesAction $findMissingTables, ApplyRetentionAction $applyRetention, SealNextBatchAction $seal, DrainSealedBatchAction $drain): int
    {
        if ($this->option('retry-quarantined')) {
            $spool->requestReplay();
            $this->info('Requested. The running drainer acts on it between two batches.');

            return self::SUCCESS;
        }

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

            return $this->drainUntilTimeIsUp($spool, $findMissingTables, $applyRetention, $seal, $drain);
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

    private function drainUntilTimeIsUp(Spool $spool, FindMissingTablesAction $findMissingTables, ApplyRetentionAction $applyRetention, SealNextBatchAction $seal, DrainSealedBatchAction $drain): int
    {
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
                    $isPrepared = true;
                }

                // Finish what is sealed before taking more: until then its batches have no receipts, and a
                // resend of one would be stored again.
                $this->sealed = $spool->nextSealed() ?? $this->sealNext($spool, $seal);

                if ($this->sealed !== null) {
                    $drain($this->sealed);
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
            } catch (ClickHouseException $exception) {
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
            $spool->replayQuarantined();
        }

        return $spool->nextSealed() ?? $seal();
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
