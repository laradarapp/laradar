<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\DTOs\Events\RequestEventDto;
use App\DTOs\Events\UnreadableRecordException;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\Spool\BatchReader;
use App\Services\Spool\Spool;
use App\Services\Spool\UnreadableBatchException;
use Generator;
use RuntimeException;

final readonly class DrainSealedBatchAction
{
    public function __construct(
        private Spool $spool,
        private BatchReader $reader,
        private ClickHouse $clickHouse,
    ) {}

    /**
     * Stores every record of one sealed directory and a receipt for each of its batches, then deletes it.
     *
     * Rows, receipts and tokens depend on nothing but the directory, so a retry after a failure or a kill at
     * any moment sends the same rows under the same token, and ClickHouse skips what it already has.
     *
     * @throws ClickHouseException when a table could not be stored. The directory says which ones were
     */
    public function __invoke(string $sealed): void
    {
        // Once the receipts are stored nothing is decoded again, whatever is left of the directory.
        if (! $this->spool->isStored($sealed, 'ingest_receipts')) {
            $this->store($sealed);
        }

        $this->spool->finish($sealed);
    }

    private function store(string $sealed): void
    {
        // Read once before anything is sent, and once more to send it: memory stays flat, and the rows of
        // every batch are counted even when an earlier run stored them.
        $eventCounts = [];

        foreach ($this->spool->sources($sealed) as $source) {
            $eventCounts[$source] = iterator_count($this->rows($source));
        }

        if (! $this->spool->isStored($sealed, 'request_events')) {
            $this->insert($sealed, 'request_events', $this->rowsOfAll(array_keys($eventCounts)));
        }

        $this->insert($sealed, 'ingest_receipts', $this->receipts($sealed, $eventCounts));
    }

    /**
     * @param  iterable<array<string, int|string>>  $rows
     */
    private function insert(string $sealed, string $table, iterable $rows): void
    {
        $this->clickHouse->insert($table, $rows, basename($sealed).":{$table}");
        $this->spool->markStored($sealed, $table);
    }

    /**
     * @param  list<string>  $sources
     * @return Generator<array<string, int|string>>
     */
    private function rowsOfAll(array $sources): Generator
    {
        foreach ($sources as $source) {
            yield from $this->rows($source);
        }
    }

    /**
     * Yields the rows one at a time, so memory does not grow with the batch.
     *
     * @return Generator<array<string, int|string>>
     */
    private function rows(string $source): Generator
    {
        [$environmentUuid] = $this->spool->identify($source);

        try {
            foreach ($this->reader->lines($source) as $number => $line) {
                $record = json_decode($line, associative: true);

                if (! is_array($record)) {
                    throw new RuntimeException("Line {$number} of {$source} is not a JSON object.");
                }

                yield RequestEventDto::fromRecord($environmentUuid, $record)->toRow();
            }
        } catch (UnreadableBatchException|UnreadableRecordException $exception) {
            throw new RuntimeException("{$source}: {$exception->getMessage()}");
        }
    }

    /**
     * One receipt for each batch, also for one without rows, or its resend would be stored again.
     *
     * @param  array<string, int>  $eventCounts  the rows stored, by source
     * @return Generator<array<string, int|string>>
     */
    private function receipts(string $sealed, array $eventCounts): Generator
    {
        // The time inside the drain batch id, never the current time: a retry must send identical receipts.
        $sealedAt = hexdec(substr(str_replace('-', '', basename($sealed)), 0, 12));
        $receivedAt = gmdate('Y-m-d H:i:s', intdiv($sealedAt, 1_000)).sprintf('.%03d', $sealedAt % 1_000);

        foreach ($eventCounts as $source => $eventCount) {
            [$environmentUuid, $batchId] = $this->spool->identify($source);

            yield [
                'environment_uuid' => $environmentUuid,
                'batch_id' => $batchId,
                'event_count' => $eventCount,
                'received_at' => $receivedAt,
            ];
        }
    }
}
