<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\DTOs\Ingest\DrainPauseDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\UnrecognisedRowsException;
use App\Services\Spool\Spool;
use Closure;
use Generator;

/**
 * Stores a drain batch of which some rows may be stored already: after a failure, a kill, or a stay in quarantine.
 *
 * A known deduplication token does not prove that its rows are stored, because ClickHouse writes it down before it puts them
 * in their place. And after a power cut it can have forgotten one. So this looks for the rows, sends those that are absent,
 * and makes the hours of the summary that the batch touches again from the events, whatever they held.
 *
 * No statement of an earlier attempt may be running when this begins: see DrainCommand. Use one instance for as long as a
 * drainer runs. All that it remembers saves work, and a new one ends with the same rows.
 */
final class RepairBatchAction
{
    /** How many different rows of an environment and day are looked for. Several, because another batch may hold an equal one. */
    private const int ROWS_TO_FIND = 5;

    private const int ROWS_PER_QUESTION = 200;

    /** Receipts are kept longer than events, whatever the setting: see the migration of their table. */
    private const int RECEIPT_DAYS = 90;

    /** Far more than a rebuild needed anywhere. Without an end, an hour without memory would leave millions of statements. */
    private const int MAX_SLICES = 256;

    /** Equal keys collapse in this table, and it feeds no summary. */
    private const string NAMES = 'user_details';

    private const string RECEIPTS = 'ingest_receipts';

    /**
     * The highest token by its number that ClickHouse answered without storing the rows, by directory, table and day. One
     * that failed is not here, because it may still be stored.
     *
     * @var array<string, array<string, array<string, int>>>
     */
    private array $swallowed = [];

    /**
     * What ClickHouse has been asked to delete from the summary, until it is made again.
     *
     * @var array{sealed: string, environments: list<string>, sources: list<string>, hours: list<int>}|null
     */
    private ?array $deletion = null;

    /**
     * Why nothing more is sent of a directory, which moves to quarantine once its summary is right.
     *
     * @var array<string, ClickHouseException|UnrecognisedRowsException>
     */
    private array $refusals = [];

    /** @var array<string, int> into how many parts the groups of a table are divided, because fewer were too large */
    private array $slices = [];

    /**
     * @param  int  $days  the checked retention, from AppServiceProvider
     */
    public function __construct(
        private readonly Spool $spool,
        private readonly ClickHouse $clickHouse,
        private readonly int $days,
    ) {}

    /**
     * Stores and marks the tables. None gets its marker before the summary of all is complete: the deletion takes the hours
     * of every one of them for every source, and only the same tables make all of it again after a kill.
     *
     * @param  list<string>  $tables  those that have rows and no marker, in the order of their markers
     * @param  Closure(string): iterable<array<string, int|string>>  $rows  of one of these tables
     * @return DrainPauseDto|null null when all is stored
     *
     * @throws ClickHouseException when it must be tried again, or, as isBadData(), when the batch belongs in quarantine.
     *                             Its summary is right then
     * @throws UnrecognisedRowsException when it belongs in quarantine too
     */
    public function __invoke(string $sealed, array $tables, Closure $rows): ?DrainPauseDto
    {
        if ($tables === []) {
            return null;
        }

        try {
            $isFinished = $this->store($sealed, $tables, $rows);
        } catch (ClickHouseException $exception) {
            // Whatever was made again so far has to go as well.
            $this->deletion = null;

            throw $exception;
        }

        if ($isFinished instanceof DrainPauseDto) {
            return $isFinished;
        }

        if (isset($this->refusals[$sealed])) {
            $refusal = $this->refusals[$sealed];
            // After a replay its rows are sent again.
            unset($this->refusals[$sealed], $this->swallowed[$sealed]);

            throw $refusal;
        }

        foreach ($tables as $table) {
            $this->spool->markStored($sealed, $table);
        }

        unset($this->swallowed[$sealed]);

        return null;
    }

    /**
     * Whether a deletion for this directory goes on. Until it has ended, there is no need to read the batch.
     *
     * @throws ClickHouseException
     */
    public function pause(string $sealed): ?DrainPauseDto
    {
        if (($this->deletion['sealed'] ?? null) !== $sealed) {
            return null;
        }

        try {
            $unfinished = $this->clickHouse->unfinishedStatements();
        } catch (ClickHouseException $exception) {
            $this->deletion = null;

            throw $exception;
        }

        return $unfinished === [] ? null : new DrainPauseDto($unfinished);
    }

    /**
     * Makes the next attempt look for the rows again and send a deletion of its own, whatever became of the last one.
     */
    public function forgetDeletion(): void
    {
        $this->deletion = null;
    }

    /**
     * Stores and marks the receipts, once every table has its marker.
     *
     * @param  list<array<string, int|string>>  $receipts  all of one time
     * @return DrainPauseDto|null null when they are stored
     *
     * @throws ClickHouseException
     * @throws UnrecognisedRowsException
     */
    public function storeReceipts(string $sealed, array $receipts): ?DrainPauseDto
    {
        if ($receipts !== []) {
            $receivedAt = (string) $receipts[0]['received_at'];
            $batches = array_map(
                fn (array $receipt): array => [(string) $receipt['environment_uuid'], (string) $receipt['batch_id']], $receipts,
            );

            $isSent = $this->storeAbsent(
                $sealed, self::RECEIPTS, 'received_at', self::RECEIPT_DAYS,
                // Never by batch alone: the records that were set aside from a batch get a receipt beside that of the batch.
                function () use ($batches, $receivedAt): array {
                    $stored = $this->clickHouse->storedBatches($batches, $receivedAt);
                    $absent = array_filter($batches, fn (array $batch): bool => ! in_array($batch, $stored, true));

                    return $absent === [] ? [] : [substr($receivedAt, 0, 10) => array_fill_keys(array_column($absent, 0), true)];
                },
                fn (): array => $receipts,
            );

            if (! $isSent || $this->clickHouse->unfinishedStatements() !== []) {
                return new DrainPauseDto;
            }
        }

        $this->spool->markStored($sealed, self::RECEIPTS);
        unset($this->swallowed[$sealed]);

        return null;
    }

    /**
     * @param  list<string>  $tables
     * @param  Closure(string): iterable<array<string, int|string>>  $rows
     */
    private function store(string $sealed, array $tables, Closure $rows): ?DrainPauseDto
    {
        if (($this->deletion['sealed'] ?? null) !== $sealed) {
            $this->deletion = null;
            $touched = $this->send($sealed, $tables, $rows);

            if ($touched === null) {
                return new DrainPauseDto;
            }

            if ($touched['hours'] !== []) {
                $this->clickHouse->deleteSummary($touched['environments'], $touched['sources'], $touched['hours'], basename($sealed));
                $this->deletion = ['sealed' => $sealed, ...$touched];

                $pause = $this->pause($sealed);

                if ($pause !== null) {
                    return $pause;
                }
            }
        }

        if ($this->deletion !== null) {
            ['environments' => $environments, 'sources' => $sources, 'hours' => $hours] = $this->deletion;
            $this->deletion = null;

            // Someone ended the deletion. What it left would be counted twice.
            if ($this->clickHouse->countSummary($environments, $sources, $hours) > 0) {
                return new DrainPauseDto;
            }

            $this->rebuild($environments, $sources, $hours, basename($sealed));
        }

        // One that came to light only now may have changed the summary.
        return $this->clickHouse->unfinishedStatements() === [] ? null : new DrainPauseDto;
    }

    /**
     * Sends what is absent of each table, unless the batch was refused before.
     *
     * @param  list<string>  $tables
     * @param  Closure(string): iterable<array<string, int|string>>  $rows
     * @return array{environments: list<string>, sources: list<string>, hours: list<int>}|null the part of the summary to
     *                                                                                         make again, or null when it has to be asked first what is running
     */
    private function send(string $sealed, array $tables, Closure $rows): ?array
    {
        $hours = [];
        $environments = [];

        foreach ($tables as $table) {
            $samples = [];

            if ($table !== self::NAMES) {
                $samples = $this->read($rows($table), $hours);

                foreach ($samples as $environmentsOfDay) {
                    $environments += $environmentsOfDay;
                }
            }

            if (isset($this->refusals[$sealed])) {
                continue;
            }

            try {
                if ($table === self::NAMES) {
                    $this->clickHouse->insert($table, $rows($table), basename($sealed).":{$table}:".bin2hex(random_bytes(8)), basename($sealed));
                } elseif (! $this->storeAbsent(
                    $sealed, $table, 'timestamp', $this->days,
                    fn (): array => $this->absent($table, $samples),
                    fn (): iterable => $rows($table),
                )) {
                    return null;
                }
            } catch (UnrecognisedRowsException $exception) {
                $this->refusals[$sealed] = $exception;

                return null;
            } catch (ClickHouseException $exception) {
                if (! $exception->isBadData()) {
                    throw $exception;
                }

                $this->refusals[$sealed] = $exception;

                return null;
            }
        }

        $oldest = $this->oldestDay($this->days);
        $sources = array_column(array_filter(
            FindMissingTablesAction::SOURCES, fn (array $view): bool => in_array($view[0], $tables, true),
        ), 1);

        return [
            'environments' => array_map(strval(...), array_keys($environments)),
            'sources' => array_values(array_unique($sources)),
            // The events of older ones are gone, and their summary may still be there.
            'hours' => array_values(array_map(
                fn (string $hour): int => (int) strtotime("{$hour}:00:00 UTC"),
                array_filter(array_keys($hours), fn (string $hour): bool => substr($hour, 0, 10) >= $oldest),
            )),
        ];
    }

    /**
     * Sends the rows of the days and environments that are absent, until none is.
     *
     * First under the token of the first attempt, never under a random one: if that attempt's insert arrives only now,
     * ClickHouse stores one of the two. When that token is known without the rows, they go under the next. The same holds from
     * each to the next, and there is no last one.
     *
     * @param  string  $column  that dates the rows
     * @param  Closure(): array<string, array<string, true>>  $look  finds what is absent, by day and environment
     * @param  Closure(): iterable<array<string, int|string>>  $rows
     * @return bool false when nothing was sent because a statement is running
     *
     * @throws UnrecognisedRowsException
     */
    private function storeAbsent(string $sealed, string $table, string $column, int $retentionDays, Closure $look, Closure $rows): bool
    {
        $absent = $look();

        // Also when nothing is: rows are visible while the views of their insert still run.
        if ($this->clickHouse->unfinishedStatements() !== []) {
            return false;
        }

        while (true) {
            $oldest = $this->oldestDay($retentionDays);
            $swallowed = $this->swallowed[$sealed][$table] ?? [];
            // ClickHouse deletes older ones again, so once is enough for them.
            $absent = array_filter($absent, fn (string $day): bool => $day >= $oldest || ! isset($swallowed[$day]), ARRAY_FILTER_USE_KEY);

            if ($absent === []) {
                return true;
            }

            $days = array_keys($absent);
            $environments = array_map(strval(...), array_keys(array_merge(...array_values($absent))));
            $number = 1 + min(array_map(fn (string $day): int => $swallowed[$day] ?? 0, $days));

            $before = $this->clickHouse->countRows($table, $column, $environments, $days);
            $this->clickHouse->insert(
                $table,
                $this->only($absent, $column, $rows()),
                basename($sealed).":{$table}".($number === 1 ? '' : ":{$number}"),
                basename($sealed),
            );
            $left = $look();
            $after = $this->clickHouse->countRows($table, $column, $environments, $days);

            foreach ($absent as $day => $environmentsOfDay) {
                $isExpired = $day < $oldest;
                $stillAbsent = array_intersect_key($environmentsOfDay, $left[$day] ?? []);

                foreach ($isExpired ? [] : $stillAbsent as $environment => $_) {
                    if (($after[$day][$environment] ?? 0) > ($before[$day][$environment] ?? 0)) {
                        throw new UnrecognisedRowsException($table, $day);
                    }
                }

                if ($isExpired || $stillAbsent !== []) {
                    $this->swallowed[$sealed][$table][$day] = max($number, $swallowed[$day] ?? 0);
                }
            }

            $absent = $left;
        }
    }

    /**
     * @param  array<string, array<string, true>>  $absent
     * @param  iterable<array<string, int|string>>  $rows
     * @return Generator<array<string, int|string>>
     */
    private function only(array $absent, string $column, iterable $rows): Generator
    {
        foreach ($rows as $row) {
            if (isset($absent[substr((string) $row[$column], 0, 10)][$row['environment_uuid']])) {
                yield $row;
            }
        }
    }

    /**
     * Picks the rows to look for, and counts how often each is in the batch.
     *
     * @param  iterable<array<string, int|string>>  $rows
     * @param  array<string, true>  $hours  to which the hours of the rows are added, such as 2026-12-31 10
     * @return array<string, array<string, array<string, array{event: array{environment_uuid: string, group_hash: string|null, timestamp: string, execution: string}, count: int}>>>
     *                                                                                                                                                                               by day and environment
     */
    private function read(iterable $rows, array &$hours): array
    {
        $samples = [];

        foreach ($rows as $row) {
            $event = [
                'environment_uuid' => (string) $row['environment_uuid'],
                'group_hash' => isset($row['group_hash']) ? (string) $row['group_hash'] : null,
                'timestamp' => (string) $row['timestamp'],
                // Text of a record never becomes part of a question.
                'execution' => md5((string) $row['execution_id']),
            ];
            $day = substr($event['timestamp'], 0, 10);
            $key = implode(' ', $event);

            $hours[substr($event['timestamp'], 0, 13)] = true;
            $environmentUuid = $event['environment_uuid'];

            if (isset($samples[$day][$environmentUuid][$key])) {
                $samples[$day][$environmentUuid][$key]['count']++;
            } elseif (count($samples[$day][$environmentUuid] ?? []) < self::ROWS_TO_FIND) {
                $samples[$day][$environmentUuid][$key] = ['event' => $event, 'count' => 1];
            }
        }

        return $samples;
    }

    /**
     * Each insert is one block, of which ClickHouse makes one part for each day: a day is stored whole or not at all. So a
     * few rows speak for all. Each environment is judged by itself, because one that was deleted hides its rows, and one
     * that always sends equal records must not make those of another look stored.
     *
     * @param  array<string, array<string, array<string, array{event: array{environment_uuid: string, group_hash: string|null, timestamp: string, execution: string}, count: int}>>>  $samples
     * @return array<string, array<string, true>> by day and environment
     */
    private function absent(string $table, array $samples): array
    {
        $wanted = [];

        foreach ($samples as $environments) {
            foreach ($environments as $sample) {
                array_push($wanted, ...array_values($sample));
            }
        }

        $absent = [];

        foreach (array_chunk($wanted, self::ROWS_PER_QUESTION) as $chunk) {
            foreach ($this->clickHouse->countEqual($table, array_column($chunk, 'event')) as $index => $number) {
                ['event' => $event, 'count' => $count] = $chunk[$index];

                if ($number < $count) {
                    $absent[substr($event['timestamp'], 0, 10)][$event['environment_uuid']] = true;
                }
            }
        }

        return $absent;
    }

    /**
     * Makes everything that was deleted again: each source from all of its tables, in all of the hours.
     *
     * @param  list<string>  $environments
     * @param  list<string>  $sources
     * @param  list<int>  $hours
     */
    private function rebuild(array $environments, array $sources, array $hours, string $drainBatch): void
    {
        $days = [];

        foreach ($hours as $hour) {
            $days[gmdate('Y-m-d', $hour)][] = $hour;
        }

        foreach (FindMissingTablesAction::SOURCES as $view => [$table, $source]) {
            if (! in_array($source, $sources, true)) {
                continue;
            }

            foreach ($days as $hoursOfDay) {
                $slices = $this->slices[$table] ?? 1;

                try {
                    if ($source === 'log') {
                        // All lines of an hour are in one of three groups, so only fewer hours make a statement smaller.
                        foreach (array_chunk($hoursOfDay, (int) ceil(count($hoursOfDay) / $slices)) as $some) {
                            $this->clickHouse->rebuildSummary($view, $table, $source, $environments, $some, $drainBatch);
                        }

                        continue;
                    }

                    for ($slice = 0; $slice < $slices; $slice++) {
                        $this->clickHouse->rebuildSummary($view, $table, $source, $environments, $hoursOfDay, $drainBatch, $slices, $slice);
                    }
                } catch (ClickHouseException $exception) {
                    if ($exception->isTooLarge()) {
                        $this->slices[$table] = min(2 * $slices, self::MAX_SLICES);
                    }

                    throw $exception;
                }
            }
        }
    }

    /**
     * @return string the first day that ClickHouse still keeps. By its own clock, because its retention goes by that
     */
    private function oldestDay(int $retentionDays): string
    {
        return gmdate('Y-m-d', (int) strtotime($this->clickHouse->today().' UTC') - $retentionDays * 86_400);
    }
}
