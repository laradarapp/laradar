<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\DTOs\Events\EventDto;
use App\DTOs\Events\UnreadableRecordException;
use App\DTOs\Ingest\DrainPauseDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\UnrecognisedRowsException;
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
    /**
     * The tables of all types of record, in the order in which they are filled. The receipts follow them, because
     * a receipt says that everything else is stored. A new table goes to the end, so that a batch which an older release
     * began keeps the order of its markers.
     */
    private const array TABLES = [
        'request_events',
        'query_events',
        'outgoing_request_events',
        'exception_events',
        'cache_events',
        'log_events',
        'user_details',
        'queued_job_events',
        'job_attempt_events',
        'command_events',
        'scheduled_task_events',
        'mail_events',
        'notification_events',
    ];

    /**
     * How many bytes the set-aside records of one batch may take, one by one, or else SET_ASIDE_FACTOR times the
     * compressed batch where that is more. Beyond it the batch is set aside whole: 230 bytes of gzip can hold
     * 100,000 unreadable lines, which would take 7 MB. Depends on the batch alone, so a retry decides the same.
     */
    private const int SET_ASIDE_BYTES = 1_048_576;

    private const int SET_ASIDE_FACTOR = 4;

    public function __construct(
        private Spool $spool,
        private BatchReader $reader,
        private RecordDecoder $decoder,
        private SetAsideFile $setAside,
        private ClickHouse $clickHouse,
        private RepairBatchAction $repair,
    ) {}

    /**
     * Stores every readable record of one sealed directory and a receipt for each of its batches, sets the
     * unreadable records aside, then deletes the directory.
     *
     * Rows, receipts and tokens depend on nothing but the directory, so a retry after a failure or a kill at any moment
     * chooses the same rows. It does not rely on ClickHouse recognising them: see RepairBatchAction.
     *
     * @param  bool  $isFirstAttempt  only for a directory that this process has just sealed under a new id. Of any other, some
     *                                rows may be stored
     * @return DrainPauseDto|null null when the directory is finished. Otherwise call this again after a pause
     *
     * @throws ClickHouseException when a table could not be stored. The directory says which ones were
     * @throws UnrecognisedRowsException when the directory belongs in quarantine
     */
    public function __invoke(string $sealed, bool $isFirstAttempt = false): ?DrainPauseDto
    {
        // Once the receipts are stored nothing is decoded again, whatever is left of the directory.
        if ($this->spool->isStored($sealed, 'ingest_receipts')) {
            $this->spool->finish($sealed);

            return null;
        }

        $pause = $isFirstAttempt ? null : $this->repair->pause($sealed);

        if ($pause !== null) {
            return $pause;
        }

        $left = ['set_aside' => 0, 'too_old' => 0];
        $pause = $this->store($sealed, $isFirstAttempt, $left);

        if ($pause !== null) {
            return $pause;
        }

        $this->spool->finish($sealed);

        if (array_filter($left) !== []) {
            Log::warning('Some records of a drain batch were not stored. Those set aside are in quarantine.', [
                'drain_batch' => basename($sealed),
                ...$left,
            ]);
        }

        return null;
    }

    /**
     * To be called after any error of ClickHouse, also one of a question that has nothing to do with a directory.
     */
    public function forgetDeletion(): void
    {
        $this->repair->forgetDeletion();
    }

    /**
     * Reads every source once to decide what is set aside, before anything is sent, and to count the rows. Then
     * reads them again for each table that has rows, and sends those. Memory stays flat, and a gzip that turns out
     * to be damaged at its end needs no undoing.
     *
     * A table without rows gets no marker. A retry finds none for it either.
     *
     * @param  array{set_aside: int, too_old: int}  $left  to which is added what is not stored
     */
    private function store(string $sealed, bool $isFirstAttempt, array &$left): ?DrainPauseDto
    {
        // The time inside the drain batch id, never the current time: a retry must make the same choices.
        $sealedAt = (int) hexdec(substr(str_replace('-', '', basename($sealed)), 0, 12));
        $eventCounts = [];
        $rowCounts = array_fill_keys(self::TABLES, 0);

        foreach ($this->spool->sources($sealed) as $source) {
            $counts = $this->examine($source, $sealedAt);

            $eventCounts[$source] = array_sum($counts['stored']);

            foreach ($counts['stored'] as $table => $count) {
                $rowCounts[$table] += $count;
            }

            $left['set_aside'] += $counts['set_aside'];
            $left['too_old'] += $counts['too_old'];
        }

        $tables = array_values(array_filter(
            array_keys(array_filter($rowCounts)),
            fn (string $table): bool => ! $this->spool->isStored($sealed, $table),
        ));
        $rows = fn (string $table): Generator => $this->rows(array_keys($eventCounts), $sealedAt, $table);
        $receipts = $this->receipts($eventCounts, $sealedAt);

        if (! $isFirstAttempt) {
            return ($this->repair)($sealed, $tables, $rows) ?? $this->repair->storeReceipts($sealed, iterator_to_array($receipts, false));
        }

        foreach ($tables as $table) {
            $this->insert($sealed, $table, $rows($table));
        }

        $this->insert($sealed, 'ingest_receipts', $receipts);

        return null;
    }

    /**
     * @param  iterable<array<string, int|string>>  $rows
     */
    private function insert(string $sealed, string $table, iterable $rows): void
    {
        $this->clickHouse->insert($table, $rows, basename($sealed).":{$table}", basename($sealed));
        $this->spool->markStored($sealed, $table);
    }

    /**
     * Counts the records of one source, and decides which of them are set aside if that is not decided yet. An
     * existing decision is final, even if this version could read those records: a newer version may have
     * replaced the one that decided, after it had inserted the rest.
     *
     * @return array{stored: array<string, int>, set_aside: int, too_old: int} the records to store by table
     */
    private function examine(string $source, int $sealedAt): array
    {
        $counts = ['stored' => [], 'set_aside' => 0, 'too_old' => 0];
        $decision = $this->spool->decision($source);

        if ($decision !== null) {
            foreach ($this->events($source, $sealedAt) as $event) {
                $this->count($event, $counts);
            }

            return [...$counts, 'set_aside' => count($this->setAside->lineNumbers($decision))];
        }

        try {
            $this->spool->decide($source, $this->unreadableRecords($source, $sealedAt, $counts));
        } catch (UnreadableBatchException $exception) {
            $this->spool->decide($source, $this->wholeBatch($source, $exception->getMessage()));

            return ['stored' => [], 'set_aside' => 1, 'too_old' => 0];
        }

        return $counts;
    }

    /**
     * @param  array{stored: array<string, int>, set_aside: int, too_old: int}  $counts
     */
    private function count(?EventDto $event, array &$counts): void
    {
        if ($event === null) {
            $counts['too_old']++;
        } else {
            $counts['stored'][$event::table()] = ($counts['stored'][$event::table()] ?? 0) + 1;
        }
    }

    /**
     * @param  array{stored: array<string, int>, set_aside: int, too_old: int}  $counts
     * @return Generator<array{line: int, reason: string, data: string}>
     *
     * @throws UnreadableBatchException possibly after some records
     */
    private function unreadableRecords(string $source, int $sealedAt, array &$counts): Generator
    {
        [$environmentUuid] = $this->spool->identify($source);
        $compressedBytes = $this->reader->compressedBytes($source);
        // Records that were set aside one by one stay so. Their batch is gone, and they take no more space than before.
        $maxBytes = $compressedBytes === null ? PHP_INT_MAX : max(self::SET_ASIDE_BYTES, self::SET_ASIDE_FACTOR * $compressedBytes);
        $bytes = 0;

        foreach ($this->reader->lines($source) as $number => $line) {
            try {
                $this->count($this->decoder->decode($line, $environmentUuid, $sealedAt * 1_000), $counts);
            } catch (UnreadableRecordException $exception) {
                $entry = ['line' => $number, 'reason' => $exception->getMessage(), 'data' => $line];
                $bytes += $this->setAside->entryBytes(...$entry);

                // Before it is written, so that no more than this ever reaches the disk.
                if ($bytes > $maxBytes) {
                    throw new UnreadableBatchException('Too much of the batch is unreadable to set its records aside one by one.');
                }

                $counts['set_aside']++;

                yield $entry;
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
     * @param  string|null  $table  to read only the records of one table
     * @return Generator<EventDto|null> null for each event that is too old to store, or of another table
     */
    private function events(string $source, int $sealedAt, ?string $table = null): Generator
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
                    yield $this->decoder->decode($line, $environmentUuid, $sealedAt * 1_000, $table);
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
    private function rows(array $sources, int $sealedAt, string $table): Generator
    {
        foreach ($sources as $source) {
            foreach ($this->events($source, $sealedAt, $table) as $event) {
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
