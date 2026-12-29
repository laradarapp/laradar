<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\DTOs\Events\RequestEventDto;
use App\DTOs\Events\UnreadableRecordException;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\Spool\BatchReader;
use App\Services\Spool\RecordDecoder;
use App\Services\Spool\SetAsideFile;
use App\Services\Spool\Spool;
use App\Services\Spool\UnreadableBatchException;
use Generator;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final readonly class DrainSealedBatchAction
{
    public function __construct(
        private Spool $spool,
        private BatchReader $reader,
        private RecordDecoder $decoder,
        private SetAsideFile $setAside,
        private ClickHouse $clickHouse,
    ) {}

    /**
     * Stores every readable record of one sealed directory and a receipt for each of its batches, sets the
     * unreadable records aside, then deletes the directory.
     *
     * Rows, receipts and tokens depend on nothing but the directory, so a retry after a failure or a kill at
     * any moment sends the same rows under the same token, and ClickHouse skips what it already has.
     *
     * @throws ClickHouseException when a table could not be stored. The directory says which ones were
     */
    public function __invoke(string $sealed): void
    {
        // Once the receipts are stored nothing is decoded again, whatever is left of the directory.
        if ($this->spool->isStored($sealed, 'ingest_receipts')) {
            $this->spool->finish($sealed);

            return;
        }

        $left = $this->store($sealed);

        $this->spool->finish($sealed);

        if (array_filter($left) !== []) {
            Log::warning('Some records of a drain batch were not stored. Those set aside are in quarantine.', [
                'drain_batch' => basename($sealed),
                ...$left,
            ]);
        }
    }

    /**
     * Reads every source twice. The first time decides what is set aside, before anything is sent, and counts
     * the rows. The second time sends them. Memory stays flat, and a gzip that turns out to be damaged at its
     * end needs no undoing.
     *
     * @return array{set_aside: int, too_old: int} what was not stored
     */
    private function store(string $sealed): array
    {
        // The time inside the drain batch id, never the current time: a retry must make the same choices.
        $sealedAt = (int) hexdec(substr(str_replace('-', '', basename($sealed)), 0, 12));
        $eventCounts = [];
        $left = ['set_aside' => 0, 'too_old' => 0];

        foreach ($this->spool->sources($sealed) as $source) {
            $counts = $this->examine($source, $sealedAt);

            $eventCounts[$source] = $counts['stored'];
            $left['set_aside'] += $counts['set_aside'];
            $left['too_old'] += $counts['too_old'];
        }

        if (! $this->spool->isStored($sealed, 'request_events')) {
            $this->insert($sealed, 'request_events', $this->rows(array_keys($eventCounts), $sealedAt));
        }

        $this->insert($sealed, 'ingest_receipts', $this->receipts($eventCounts, $sealedAt));

        return $left;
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
     * Counts the records of one source, and decides which of them are set aside if that is not decided yet. An
     * existing decision is final, even if this version could read those records: a newer version may have
     * replaced the one that decided, after it had inserted the rest.
     *
     * @return array{stored: int, set_aside: int, too_old: int}
     */
    private function examine(string $source, int $sealedAt): array
    {
        $counts = ['stored' => 0, 'set_aside' => 0, 'too_old' => 0];
        $decision = $this->spool->decision($source);

        if ($decision !== null) {
            foreach ($this->events($source, $sealedAt) as $event) {
                $counts[$event === null ? 'too_old' : 'stored']++;
            }

            return [...$counts, 'set_aside' => count($this->setAside->lineNumbers($decision))];
        }

        try {
            $this->spool->decide($source, $this->unreadableRecords($source, $sealedAt, $counts));
        } catch (UnreadableBatchException $exception) {
            $this->spool->decide($source, $this->wholeBatch($source, $exception->getMessage()));

            return ['stored' => 0, 'set_aside' => 1, 'too_old' => 0];
        }

        return $counts;
    }

    /**
     * @param  array{stored: int, set_aside: int, too_old: int}  $counts
     * @return Generator<array{line: int, reason: string, data: string}>
     *
     * @throws UnreadableBatchException possibly after some records
     */
    private function unreadableRecords(string $source, int $sealedAt, array &$counts): Generator
    {
        [$environmentUuid] = $this->spool->identify($source);

        foreach ($this->reader->lines($source) as $number => $line) {
            try {
                $event = $this->decoder->decode($line, $environmentUuid, $sealedAt * 1_000);
                $counts[$event === null ? 'too_old' : 'stored']++;
            } catch (UnreadableRecordException $exception) {
                $counts['set_aside']++;

                yield ['line' => $number, 'reason' => $exception->getMessage(), 'data' => $line];
            }
        }
    }

    /**
     * @return iterable<array{line: int, reason: string, data: string}>
     */
    private function wholeBatch(string $source, string $reason): iterable
    {
        if (str_ends_with($source, '.replay')) {
            // It was set aside whole before, so it holds nothing but that entry.
            return $this->setAside->entries($source);
        }

        $data = @file_get_contents($source);

        if ($data === false) {
            throw new RuntimeException("Could not read {$source}.");
        }

        return [['line' => SetAsideFile::WHOLE_BATCH, 'reason' => $reason, 'data' => $data]];
    }

    /**
     * Reads the records of one source that are not set aside.
     *
     * @return Generator<RequestEventDto|null> null for each event that is too old to store
     */
    private function events(string $source, int $sealedAt): Generator
    {
        [$environmentUuid] = $this->spool->identify($source);
        $decision = $this->spool->decision($source);
        $setAside = $decision === null ? [] : array_flip($this->setAside->lineNumbers($decision));

        if (isset($setAside[SetAsideFile::WHOLE_BATCH])) {
            return;
        }

        try {
            foreach ($this->reader->lines($source) as $number => $line) {
                if (! isset($setAside[$number])) {
                    yield $this->decoder->decode($line, $environmentUuid, $sealedAt * 1_000);
                }
            }
        } catch (UnreadableBatchException|UnreadableRecordException $exception) {
            // It was readable when that was decided, so the decoder became stricter or the disk is failing.
            // Setting it aside now could store it twice, or lose it.
            throw new RuntimeException("{$source} cannot be read any more. {$exception->getMessage()}");
        }
    }

    /**
     * Yields the rows one at a time, so memory does not grow with the batch.
     *
     * @param  list<string>  $sources
     * @return Generator<array<string, int|string>>
     */
    private function rows(array $sources, int $sealedAt): Generator
    {
        foreach ($sources as $source) {
            foreach ($this->events($source, $sealedAt) as $event) {
                if ($event !== null) {
                    yield $event->toRow();
                }
            }
        }
    }

    /**
     * One receipt for each batch, also for one without rows, or its resend would be stored again.
     *
     * @param  array<string, int>  $eventCounts  the rows stored, by source
     * @return Generator<array<string, int|string>>
     */
    private function receipts(array $eventCounts, int $sealedAt): Generator
    {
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
