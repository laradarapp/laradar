<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\Spool\Spool;

final readonly class SealNextBatchAction
{
    /**
     * With the limits on one batch, this keeps an insert within one block, at most 500,000 records, and within the
     * memory of a small ClickHouse: one of 2 GB can store five full batches of different queries, but not ten.
     */
    public const int BATCHES = 5;

    public function __construct(private Spool $spool, private ClickHouse $clickHouse) {}

    /**
     * Seals the waiting batches whose turn it is, and deletes those that are stored already. Only call this when nothing
     * is sealed: a batch has no receipt until its drain batch is finished.
     *
     * @return string|null the sealed directory, or null when nothing new is waiting
     *
     * @throws ClickHouseException when the receipts cannot be read. Nothing has been moved or deleted then
     */
    public function __invoke(): ?string
    {
        foreach (array_chunk($this->spool->waiting(), self::BATCHES) as $files) {
            $stored = $this->clickHouse->storedBatches(array_map($this->spool->identify(...), $files));
            $resent = array_values(array_filter(
                $files,
                fn (string $file): bool => in_array($this->spool->identify($file), $stored, true),
            ));

            if ($resent !== []) {
                $this->spool->discard($resent);
            }

            $new = array_values(array_diff($files, $resent));

            if ($new !== []) {
                return $this->spool->seal($new);
            }
        }

        return null;
    }
}
