<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Actions\Ingest\FindMissingTablesAction;
use App\DTOs\Alerts\CandidateDto;
use App\DTOs\Alerts\InstallStateDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\Spool\Spool;
use App\Services\Spool\SpoolStatus;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Finds out whether this install is behind or in trouble. It only reads the spool.
 */
final readonly class CheckInstallAction
{
    /** As the banner says it. */
    private const int BEHIND_AFTER_SECONDS = 300;

    /**
     * @param  int  $minimumFreeBytes  the checked setting of ingest, from AppServiceProvider
     */
    public function __construct(
        private SpoolStatus $spool,
        private FindMissingTablesAction $findMissingTables,
        private int $minimumFreeBytes,
    ) {}

    public function __invoke(): InstallStateDto
    {
        [$facts, $unknown] = $this->checkSpool();

        try {
            $missing = ($this->findMissingTables)(ClickHouse::ASIDE_SECONDS);

            if ($missing !== []) {
                $facts[InstallStateDto::TABLES] = [
                    'count' => count($missing), 'names' => array_slice($missing, 0, CandidateDto::MOST_NAMED),
                ];
            }
        } catch (ClickHouseException $exception) {
            Log::warning('ClickHouse could not be asked, so no environment is judged in this round.', [
                'code' => $exception->getCode(), 'error' => $exception->errorName,
            ]);
            $unknown[] = InstallStateDto::TABLES;
        }

        return new InstallStateDto($facts, $unknown);
    }

    /**
     * @return array{array<string, array<string, mixed>>, list<string>} the facts, and what could not be found out
     */
    private function checkSpool(): array
    {
        try {
            $status = $this->spool->read();
        } catch (RuntimeException $exception) {
            // Names a path and nothing else.
            Log::warning('The spool could not be read.', ['message' => $exception->getMessage()]);

            return [[], [InstallStateDto::BACKLOG, InstallStateDto::QUARANTINE, InstallStateDto::DISK, InstallStateDto::REFUSING]];
        }

        $facts = [];

        if ($status->oldestAgeSeconds > self::BEHIND_AFTER_SECONDS) {
            $facts[InstallStateDto::BACKLOG] = ['count' => $status->waiting, 'age' => $status->oldestAge];
        }

        if ($status->quarantined > 0) {
            $facts[InstallStateDto::QUARANTINE] = ['count' => $status->quarantined];
        }

        if ($status->isFull === null) {
            return [$facts, [InstallStateDto::DISK, InstallStateDto::REFUSING]];
        }

        if ($status->isFull) {
            $facts[InstallStateDto::DISK] = ['free' => (int) $status->freeBytes];
        }

        // The same comparison as that of ingest, in Spool::checkFreeSpace(). Without a spool yet there is nothing to compare.
        if ($status->freeBytes !== null && $status->freeBytes < max($this->minimumFreeBytes, Spool::LEAST_FLOOR_BYTES)) {
            $facts[InstallStateDto::REFUSING] = ['free' => (int) $status->freeBytes];
        }

        return [$facts, []];
    }
}
