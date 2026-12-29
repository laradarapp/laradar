<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Ingest\DrainSealedBatchAction;
use App\Services\ClickHouse\ClickHouseException;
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
#[Signature('laradar:drain {--once : Stop when the spool is empty or at the first error}')]
#[Description('Store accepted batches in ClickHouse. Exits every hour, so run it under a supervisor')]
final class DrainCommand extends Command
{
    private const int IDLE_SECONDS = 1;

    private const int RETRY_SECONDS = 5;

    public function handle(Spool $spool, DrainSealedBatchAction $drain): int
    {
        $spool->recover();
        $stopAt = now()->addHour();

        while (now()->lessThan($stopAt)) {
            $sealed = null;

            try {
                // Finish what is sealed before taking more.
                $waiting = array_slice($spool->waiting(), 0, 10);
                $sealed = $spool->nextSealed() ?? ($waiting === [] ? null : $spool->seal($waiting));

                if ($sealed !== null) {
                    $drain($sealed);

                    continue;
                }
            } catch (Throwable $exception) {
                $this->logFailure($sealed, $exception);

                if ($this->option('once')) {
                    return self::FAILURE;
                }

                Sleep::for(self::RETRY_SECONDS)->seconds();

                continue;
            }

            if ($this->option('once')) {
                return self::SUCCESS;
            }

            Sleep::for(self::IDLE_SECONDS)->seconds();
        }

        return self::SUCCESS;
    }

    /**
     * Never logs the exception itself: its message or trace could hold the monitored application's data. Our
     * own code throws plain RuntimeExceptions, whose messages are written to hold none.
     */
    private function logFailure(?string $sealed, Throwable $exception): void
    {
        $context = [
            'drain_batch' => $sealed === null ? null : basename($sealed),
            'exception' => $exception::class,
        ];

        if ($exception instanceof ClickHouseException) {
            $context += ['code' => $exception->getCode(), 'error' => $exception->errorName];
        } elseif ($exception::class === RuntimeException::class) {
            $context += ['message' => $exception->getMessage()];
        }

        Log::error('Could not drain the spool. Nothing is lost: the same batch is tried again.', $context);
    }
}
