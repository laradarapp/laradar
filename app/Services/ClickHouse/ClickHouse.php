<?php

declare(strict_types=1);

namespace App\Services\ClickHouse;

use ClickHouseDB\Client;
use ClickHouseDB\Exception\DatabaseException;
use ClickHouseDB\Transport\StreamWrite;
use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * The only code that talks to ClickHouse.
 */
final class ClickHouse
{
    // For a question beside what a page is about, which ClickHouse answers from memory.
    public const int ASIDE_SECONDS = 3;

    // The largest permitted insert took under 3 seconds, and a change of retention over 92 daily parts about 5.
    // A timeout is safe but repeats the same work, so size alone must never reach it.
    public const int PIPELINE_SECONDS = 120;

    private const float CONNECT_SECONDS = 3;

    // Someone is waiting for the page.
    private const int READ_SECONDS = 10;

    // Someone is waiting for this too, and it is one of many: see DeleteEventsAction.
    private const int DELETE_SECONDS = 3;

    /**
     * Keeps each insert one block in its table and in every view's target. Deduplication works per block, so
     * a retry that is cut differently would be stored twice. The rows are four times what a drain batch can hold,
     * and 0 removes the limits by size.
     */
    private const string ONE_BLOCK = 'max_insert_block_size = 2000000, max_insert_block_size_bytes = 0, '
        .'min_insert_block_size_rows = 2000000, min_insert_block_size_bytes = 0';

    /** The hours that a batch touches. The same for what is deleted and for what must be gone. */
    private const string SUMMARY = 'environment_uuid IN {environments:Array(UUID)} AND source IN {sources:Array(String)} '
        .'AND bucket IN {hours:Array(UInt32)}';

    /** How the query_id of every insert, delete and rebuild of the drainer begins. */
    private const string DRAINER = 'laradar-drain:';

    private readonly Client $client;

    /**
     * The statements of the last drain batch that ClickHouse has answered without an error. It lists one for some
     * milliseconds more, although nothing of it is left to happen. One whose outcome is unknown is never here.
     *
     * @var list<string> each a query_id
     */
    private array $answered = [];

    /** The drain batch that these belong to. */
    private ?string $answeredBatch = null;

    /**
     * @param  Closure|null  $afterStatement  for the tests that kill the drainer: called after every insert, every delete
     *                                        from the summary and every statement that makes a part of it again
     */
    public function __construct(
        string $host,
        int $port,
        string $database,
        string $username,
        string $password,
        private readonly ?Closure $afterStatement = null,
    ) {
        $this->client = new Client(
            ['host' => $host, 'port' => $port, 'username' => $username, 'password' => $password],
            ['database' => $database],
        );
        $this->client->setConnectTimeOut(self::CONNECT_SECONDS);
    }

    /**
     * Runs a statement that returns nothing, such as DDL.
     */
    public function statement(string $sql): void
    {
        $this->client->setTimeout(self::PIPELINE_SECONDS);

        try {
            $this->client->write($sql);
        } catch (Throwable $exception) {
            throw $this->withoutSql($exception);
        }
    }

    /**
     * Stores the rows in one insert. ClickHouse accepts a known token with different rows, reports success
     * and stores nothing, so the token must be new for every new set of rows.
     *
     * The table and token are part of the SQL: they must come from our own constants and UUIDs, never from
     * a payload.
     *
     * An answer does not prove that the rows are there: ClickHouse writes a token down before it puts the rows in their
     * place, so after a kill between the two it takes the same insert for a known one. See RepairBatchAction.
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @param  string|null  $drainBatch  the drain batch of the rows, by which unfinishedStatements() finds this insert
     */
    public function insert(string $table, iterable $rows, string $deduplicationToken, ?string $drainBatch = null): void
    {
        $stream = fopen('php://temp', 'w+b');
        $isEmpty = true;

        foreach ($rows as $row) {
            $line = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";

            if (fwrite($stream, $line) !== strlen($line)) {
                throw new RuntimeException("Could not buffer the rows for {$table}.");
            }

            $isEmpty = false;
        }

        if ($isEmpty) {
            fclose($stream);

            return;
        }

        rewind($stream);

        // The rows travel as the request body. The client's writeWithParams() would put them in the URL.
        $sql = "INSERT INTO {$table} SETTINGS insert_deduplication_token = '{$deduplicationToken}', "
            .'async_insert = 0, deduplicate_blocks_in_dependent_materialized_views = 1, '
            // A backlog may span more days, and so partitions, than the default limit of 100.
            .'max_partitions_per_insert_block = 0, '
            // Parsing in parallel is faster, but takes up to a third more memory. An insert that ran a small server
            // out of memory would be retried forever, and hold up every environment behind it.
            .'input_format_parallel_parsing = 0, '
            // By default ClickHouse drops the values of a column that the table lacks, as before a migration has run.
            .'input_format_skip_unknown_fields = 0, '.self::ONE_BLOCK.' FORMAT JSONEachRow';

        $this->client->setTimeout(self::PIPELINE_SECONDS);
        $id = $drainBatch === null ? null : $this->statementId($drainBatch, $table);

        if ($id !== null) {
            // The client takes no settings for a single call of this method.
            $this->client->settings()->set('query_id', $id);
        }

        try {
            $this->client->streamWrite(new StreamWrite($stream), $sql);
        } catch (Throwable $exception) {
            throw $this->withoutMessage("Insert into {$table}", $exception, neverQuarantines: false);
        } finally {
            // Without a value it is left out of the next request.
            $this->client->settings()->set('query_id', null);
        }

        $this->stated($drainBatch, $id);
    }

    /**
     * Finds what ClickHouse still does for the drainer: statements that an earlier attempt or an earlier process sent, also
     * those of a release that did not name them, and deletions from the summary. Not those that it has answered to us.
     *
     * An insert is visible only once about 256 KB of its rows have arrived. One that was cut off before stores nothing.
     *
     * @return list<array<string, string|float>> for the log: a query_id or a mutation with its table, for how many seconds
     *                                           it has run, and the name of the error that holds a mutation up
     *
     * @throws ClickHouseException also when this user may not read these system tables
     */
    public function unfinishedStatements(): array
    {
        $statements = $this->read(
            "SELECT query_id, round(elapsed, 1) AS seconds FROM system.processes
            WHERE current_database = currentDatabase() AND (
                startsWith(query_id, {prefix:String})
                OR query_kind = 'Insert' AND position(query, 'insert_deduplication_token') > 0
            ) ORDER BY elapsed DESC",
            ['prefix' => self::DRAINER],
        );
        // One that is not listed any more never comes back.
        $this->answered = array_values(array_intersect($this->answered, array_column($statements, 'query_id')));
        $statements = array_filter($statements, fn (array $row): bool => ! in_array($row['query_id'], $this->answered, true));
        $mutations = $this->read(
            "SELECT mutation_id, dateDiff('second', create_time, now()) AS seconds, latest_fail_error_code_name AS error
            FROM system.mutations
            WHERE database = currentDatabase() AND table = 'event_rollups' AND NOT is_done ORDER BY create_time",
        );

        return [
            ...array_map(fn (array $row): array => [
                'query_id' => $row['query_id'], 'elapsed' => (float) $row['seconds'],
            ], array_values($statements)),
            ...array_map(fn (array $row): array => [
                'mutation' => $row['mutation_id'], 'table' => 'event_rollups', 'elapsed' => (float) $row['seconds'], 'error' => $row['error'],
            ], $mutations),
        ];
    }

    /**
     * @return string the day by ClickHouse's own clock, in UTC, by which it deletes what is past the retention
     */
    public function today(): string
    {
        return $this->read("SELECT toString(toDate(now('UTC'))) AS today")[0]['today'];
    }

    /**
     * Counts how often events are stored that are equal to the given ones in environment, group, time and execution.
     *
     * The table is part of the SQL: it must come from our own constants.
     *
     * @param  list<array{environment_uuid: string, group_hash: string|null, timestamp: string, execution: string}>  $events
     *                                                                                                                        the execution as MD5 of its id, and null for the group in a table without one. At most
     *                                                                                                                        200, because they travel in the URL
     * @return list<int> a number for each, in the same order
     */
    public function countEqual(string $table, array $events): array
    {
        $hasGroup = isset($events[0]['group_hash']);
        $group = $hasGroup ? 'group_hash, ' : '';
        $groups = $hasGroup ? '{groups:Array(FixedString(32))}, ' : '';

        $rows = $this->read(
            'SELECT toString(environment_uuid) AS found_environment, '.($hasGroup ? 'toString(group_hash)' : "''")." AS found_group,
                toString(timestamp) AS found_time, lower(hex(MD5(execution_id))) AS found_execution, toUInt32(count()) AS number
            FROM {$table}
            WHERE (environment_uuid, {$group}timestamp) IN arrayZip({environments:Array(UUID)}, {$groups}{times:Array(DateTime64(6, 'UTC'))})
                AND toDate(timestamp) IN {days:Array(Date)} AND lower(hex(MD5(execution_id))) IN {executions:Array(String)}
            GROUP BY found_environment, found_group, found_time, found_execution",
            [
                'environments' => array_column($events, 'environment_uuid'),
                'times' => array_column($events, 'timestamp'),
                'days' => $this->days(array_column($events, 'timestamp')),
                'executions' => array_values(array_unique(array_column($events, 'execution'))),
                ...$hasGroup ? ['groups' => array_column($events, 'group_hash')] : [],
            ],
        );
        $numbers = [];

        foreach ($rows as $row) {
            $numbers["{$row['found_environment']} {$row['found_group']} {$row['found_time']} {$row['found_execution']}"] = (int) $row['number'];
        }

        return array_map(
            fn (array $event): int => $numbers["{$event['environment_uuid']} {$event['group_hash']} {$event['timestamp']} {$event['execution']}"] ?? 0,
            $events,
        );
    }

    /**
     * Counts all rows of some environments on some days.
     *
     * The table and column are part of the SQL: they must come from our own constants.
     *
     * @param  string  $column  that dates the rows
     * @param  list<string>  $environmentUuids
     * @param  list<string>  $days
     * @return array<string, array<string, int>> by day and environment. Without rows there is no entry
     */
    public function countRows(string $table, string $column, array $environmentUuids, array $days): array
    {
        $numbers = [];

        foreach ($this->read(
            "SELECT toString(toDate({$column})) AS day, toString(environment_uuid) AS environment, toUInt32(count()) AS number
            FROM {$table} WHERE environment_uuid IN {environments:Array(UUID)} AND toDate({$column}) IN {days:Array(Date)}
            GROUP BY day, environment",
            ['environments' => $environmentUuids, 'days' => $days],
        ) as $row) {
            $numbers[$row['day']][$row['environment']] = (int) $row['number'];
        }

        return $numbers;
    }

    /**
     * Deletes hours of the summary, and returns before they are gone: ClickHouse works on every part of the table, which
     * can take minutes. Ask unfinishedStatements() until it has finished, and then countSummary().
     *
     * @param  list<string>  $environmentUuids
     * @param  list<string>  $sources
     * @param  list<int>  $hours  the start of each, in seconds since the epoch
     */
    public function deleteSummary(array $environmentUuids, array $sources, array $hours, string $drainBatch): void
    {
        $this->client->setTimeout(self::PIPELINE_SECONDS);
        $id = $this->statementId($drainBatch, 'event_rollups');

        try {
            $this->client->writeWithParams(
                'DELETE FROM event_rollups WHERE '.self::SUMMARY.' SETTINGS lightweight_deletes_sync = 0',
                ['environments' => $environmentUuids, 'sources' => $sources, 'hours' => $hours],
                querySettings: ['query_id' => $id],
            );
        } catch (Throwable $exception) {
            throw $this->withoutMessage('Deletion from event_rollups', $exception);
        }

        $this->stated($drainBatch, $id);
    }

    /**
     * @param  list<string>  $environmentUuids
     * @param  list<string>  $sources
     * @param  list<int>  $hours  the start of each, in seconds since the epoch
     * @return int the rows, not the events, that the summary has for these hours
     */
    public function countSummary(array $environmentUuids, array $sources, array $hours): int
    {
        return (int) $this->read(
            'SELECT toUInt32(count()) AS number FROM event_rollups WHERE '.self::SUMMARY,
            ['environments' => $environmentUuids, 'sources' => $sources, 'hours' => $hours],
        )[0]['number'];
    }

    /**
     * Fills hours of the summary from the events, with the query of one of its views. What is there already is counted twice,
     * so delete it first.
     *
     * The view, the table, the source and the environments are part of the SQL: they must come from our own constants and
     * from the names of batches.
     *
     * @param  string  $table  that the view reads
     * @param  list<string>  $environmentUuids
     * @param  non-empty-list<int>  $hours  of one day: the start of each, in seconds since the epoch
     * @param  int  $slices  to take only the groups of one of so many parts, which needs less memory
     */
    public function rebuildSummary(
        string $view,
        string $table,
        string $source,
        array $environmentUuids,
        array $hours,
        string $drainBatch,
        int $slices = 1,
        int $slice = 0,
    ): void {
        // As ClickHouse has it, because that is what filled the other hours.
        $select = $this->read(
            'SELECT as_select FROM system.tables WHERE database = currentDatabase() AND name = {view:String}',
            ['view' => $view],
        )[0]['as_select'] ?? throw new ClickHouseException("The view {$view} is missing.", 0, null);

        // INSERT … SELECT goes by position, not by name.
        $columns = implode(', ', array_column($this->read("DESCRIBE ({$select})"), 'name'));

        $sliceOf = fn (string $group): string => $slices === 1 ? '' : " AND cityHash64({$group}) % {$slices} = {$slice}";

        // Only so that little is read: ClickHouse ignores a filter for a table that the query does not have. What is stored
        // is decided by the condition outside.
        $filter = "environment_uuid IN ('".implode("', '", $environmentUuids)."') AND timestamp >= toDateTime64(".min($hours).", 6, 'UTC')"
            .' AND timestamp < toDateTime64('.(max($hours) + 3_600).", 6, 'UTC')"
            .$sliceOf($source === 'user' ? 'lower(hex(MD5(user)))' : 'group_hash');

        $this->client->setTimeout(self::PIPELINE_SECONDS);
        $id = $this->statementId($drainBatch, 'event_rollups');

        try {
            $this->client->writeWithParams(
                "INSERT INTO event_rollups ({$columns}) SELECT {$columns} FROM ({$select})
                WHERE environment_uuid IN {environments:Array(UUID)} AND bucket IN {hours:Array(UInt32)}{$sliceOf('group_hash')}
                SETTINGS async_insert = 0, deduplicate_insert_select = 'disable',
                    additional_table_filters = {'{$table}': '".addcslashes($filter, "\\'")."'}",
                ['environments' => $environmentUuids, 'hours' => $hours],
                querySettings: ['query_id' => $id],
            );
        } catch (Throwable $exception) {
            throw $this->withoutMessage("Insert into event_rollups from {$table}", $exception);
        }

        $this->stated($drainBatch, $id);
    }

    /**
     * Reads event rows. The scope's condition is added here, so no read is possible without one.
     *
     * The table, columns and clauses are part of the SQL: they must come from our own code, never from a
     * request. Anything else is a value: write {name:Type} in the SQL and pass it by that name.
     *
     * @param  string  $table  a table, or a query in brackets that keeps the column environment_uuid
     * @param  list<string>  $columns
     * @param  array<string, string|int|list<string>>  $values
     * @return list<array<string, mixed>> without any environment always empty, also where a sum would have a row
     */
    public function select(
        EventScope|TeamEnvironmentsScope $scope,
        string $table,
        array $columns,
        string $clauses,
        array $values = [],
    ): array {
        if (array_intersect_key($values, ['environment_uuid' => true, 'environment_uuids' => true]) !== []) {
            throw new InvalidArgumentException('The environment of a read comes from its scope only.');
        }

        if ($scope instanceof TeamEnvironmentsScope && $scope->environmentUuids === []) {
            return [];
        }

        [$condition, $scoped] = $scope instanceof EventScope
            ? ['environment_uuid = {environment_uuid:UUID}', ['environment_uuid' => $scope->environmentUuid]]
            : ['environment_uuid IN {environment_uuids:Array(UUID)}', ['environment_uuids' => $scope->environmentUuids]];

        $sql = 'SELECT '.implode(', ', $columns)." FROM {$table} WHERE {$condition} {$clauses}";

        $this->client->setTimeout(self::READ_SECONDS);

        try {
            return $this->client->selectWithParams($sql, [...$values, ...$scoped])->rows();
        } catch (Throwable $exception) {
            throw $this->withoutSql($exception);
        }
    }

    /**
     * Finds the batches that are already stored, by environment and batch id. Never by batch id alone, or one
     * environment could suppress another's batch.
     *
     * @param  list<array{string, string}>  $batches  pairs of environment UUID and batch id
     * @param  string|null  $receivedAt  to find only the receipts of this time: a replay has one of its own
     * @return list<array{string, string}> the pairs that have a receipt
     */
    public function storedBatches(array $batches, ?string $receivedAt = null): array
    {
        $rows = $this->read(
            'SELECT DISTINCT environment_uuid, batch_id FROM ingest_receipts WHERE (environment_uuid, batch_id) '
                .'IN arrayZip({environment_uuids:Array(UUID)}, {batch_ids:Array(UUID)})'
                .($receivedAt === null ? '' : " AND received_at = {received_at:DateTime64(3, 'UTC')}"),
            [
                'environment_uuids' => array_column($batches, 0),
                'batch_ids' => array_column($batches, 1),
                ...$receivedAt === null ? [] : ['received_at' => $receivedAt],
            ],
        );

        return array_map(fn (array $row): array => [$row['environment_uuid'], $row['batch_id']], $rows);
    }

    /**
     * Deletes the rows of some environments, without waiting until they are gone: ClickHouse does that when it next
     * works on the table, and until then they can still be read.
     *
     * The table is part of the SQL: it must come from our own constants.
     *
     * @param  list<string>  $uuids
     */
    public function deleteEnvironments(string $table, array $uuids): void
    {
        $this->client->setTimeout(self::DELETE_SECONDS);

        try {
            $this->client->writeWithParams(
                "DELETE FROM {$table} WHERE environment_uuid IN {environment_uuids:Array(UUID)} "
                    // By default the statement returns only once every part has been worked on.
                    .'SETTINGS lightweight_deletes_sync = 0',
                ['environment_uuids' => $uuids],
            );
        } catch (Throwable $exception) {
            throw $this->withoutMessage("Deletion from {$table}", $exception);
        }
    }

    /**
     * Makes a table drop each day once all of it is older than the given number of days, hence one more. Does
     * nothing if it does so already. ClickHouse also recalculates when the existing parts expire.
     *
     * The table and column are part of the SQL: they must come from our own constants.
     *
     * @return bool whether the table was changed
     */
    public function expireAfter(int $days, string $table, string $column): bool
    {
        $ttl = "toDate({$column}) + toIntervalDay(".($days + 1).')';

        $this->client->setTimeout(self::PIPELINE_SECONDS);

        try {
            $definition = $this->client->selectWithParams(
                'SELECT engine_full FROM system.tables WHERE database = currentDatabase() AND name = {name:String}',
                ['name' => $table],
            )->fetchOne('engine_full');
        } catch (Throwable $exception) {
            throw $this->withoutSql($exception);
        }

        if (str_contains((string) $definition, " TTL {$ttl} ")) {
            return false;
        }

        $this->statement("ALTER TABLE {$table} MODIFY TTL {$ttl}");

        return true;
    }

    /**
     * @param  list<string>  $names  of tables and views
     * @param  int  $seconds  that the caller can wait
     * @return list<string> those that do not exist, in the same order
     */
    public function missingTables(array $names, int $seconds): array
    {
        $this->client->setTimeout($seconds);

        try {
            $rows = $this->client->selectWithParams(
                'SELECT name FROM system.tables WHERE database = currentDatabase() AND name IN {names:Array(String)}',
                ['names' => $names],
            )->rows();
        } catch (Throwable $exception) {
            throw $this->withoutSql($exception);
        }

        return array_values(array_diff($names, array_column($rows, 'name')));
    }

    /**
     * Returns only if ClickHouse answers and the configured database exists.
     */
    public function ping(): void
    {
        $this->client->setTimeout(self::READ_SECONDS);

        try {
            $this->client->selectWithParams('SELECT 1', [])->rows();
        } catch (Throwable $exception) {
            throw $this->withoutSql($exception);
        }
    }

    /**
     * Reads for the drainer, which can wait longer than a page.
     *
     * @param  array<string, string|list<string>|list<int>>  $values
     * @return list<array<string, mixed>>
     */
    private function read(string $sql, array $values = []): array
    {
        $this->client->setTimeout(self::PIPELINE_SECONDS);

        try {
            return $this->client->selectWithParams($sql, $values)->rows();
        } catch (Throwable $exception) {
            throw $this->withoutSql($exception);
        }
    }

    /**
     * New for every statement, because ClickHouse refuses an id that is in use.
     */
    private function statementId(string $drainBatch, string $table): string
    {
        return self::DRAINER."{$drainBatch}:{$table}:".Str::uuid7();
    }

    /**
     * To be called only after an answer without an error.
     */
    private function stated(?string $drainBatch, ?string $id): void
    {
        if ($id !== null) {
            if ($drainBatch !== $this->answeredBatch) {
                // So that it stays short while nobody asks what is running.
                $this->answered = [];
                $this->answeredBatch = $drainBatch;
            }

            $this->answered[] = $id;
        }

        if ($this->afterStatement !== null) {
            ($this->afterStatement)();
        }
    }

    /**
     * @param  list<string>  $times
     * @return list<string>
     */
    private function days(array $times): array
    {
        return array_values(array_unique(array_map(fn (string $time): string => substr($time, 0, 10), $times)));
    }

    private function withoutSql(Throwable $exception): ClickHouseException
    {
        return new ClickHouseException(
            explode("\nIN:", $exception->getMessage(), 2)[0],
            $exception->getCode(),
            $this->errorName($exception),
            neverQuarantines: true,
        );
    }

    /**
     * ClickHouse quotes the value it could not parse, so nothing of the original message is kept.
     *
     * @param  string  $what  was tried
     */
    private function withoutMessage(string $what, Throwable $exception, bool $neverQuarantines = true): ClickHouseException
    {
        $name = $this->errorName($exception);

        return new ClickHouseException(
            "{$what} failed with error {$exception->getCode()} (".($name ?? 'no ClickHouse error name').').',
            $exception->getCode(),
            $name,
            $neverQuarantines,
        );
    }

    private function errorName(Throwable $exception): ?string
    {
        return $exception instanceof DatabaseException ? $exception->getClickHouseExceptionName() : null;
    }
}
