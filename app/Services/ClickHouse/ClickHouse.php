<?php

declare(strict_types=1);

namespace App\Services\ClickHouse;

use ClickHouseDB\Client;
use ClickHouseDB\Exception\DatabaseException;
use ClickHouseDB\Transport\StreamWrite;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * The only code that talks to ClickHouse.
 */
final readonly class ClickHouse
{
    private const float CONNECT_SECONDS = 3;

    // Someone is waiting for the page.
    private const int READ_SECONDS = 10;

    // Someone is waiting for this too, and it is one of many: see DeleteEventsAction.
    private const int DELETE_SECONDS = 3;

    // The largest permitted insert took under 3 seconds, and a change of retention over 92 daily parts about 5.
    // A timeout is safe but repeats the same work, so size alone must never reach it.
    private const int PIPELINE_SECONDS = 120;

    /**
     * Keeps each insert one block in its table and in every view's target. Deduplication works per block, so
     * a retry that is cut differently would be stored twice. The rows are four times what a drain batch can hold,
     * and 0 removes the limits by size.
     */
    private const string ONE_BLOCK = 'max_insert_block_size = 2000000, max_insert_block_size_bytes = 0, '
        .'min_insert_block_size_rows = 2000000, min_insert_block_size_bytes = 0';

    private const int UNKNOWN_TABLE = 60;

    private Client $client;

    public function __construct(string $host, int $port, string $database, string $username, string $password)
    {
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
     * @param  iterable<array<string, mixed>>  $rows
     */
    public function insert(string $table, iterable $rows, string $deduplicationToken): void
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

        try {
            $this->client->streamWrite(new StreamWrite($stream), $sql);
        } catch (Throwable $exception) {
            throw $this->withoutMessage("Insert into {$table}", $exception);
        }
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
     * @return list<array{string, string}> the pairs that have a receipt
     */
    public function storedBatches(array $batches): array
    {
        $sql = 'SELECT DISTINCT environment_uuid, batch_id FROM ingest_receipts WHERE (environment_uuid, batch_id) '
            .'IN arrayZip({environment_uuids:Array(UUID)}, {batch_ids:Array(UUID)})';

        $this->client->setTimeout(self::PIPELINE_SECONDS);

        try {
            $rows = $this->client->selectWithParams($sql, [
                'environment_uuids' => array_column($batches, 0),
                'batch_ids' => array_column($batches, 1),
            ])->rows();
        } catch (Throwable $exception) {
            throw $this->withoutSql($exception);
        }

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
     * Returns only if all these tables or views exist. Otherwise it fails as a query of a missing table does.
     *
     * @param  list<string>  $names
     */
    public function requireTables(array $names): void
    {
        $this->client->setTimeout(self::PIPELINE_SECONDS);

        try {
            $rows = $this->client->selectWithParams(
                'SELECT name FROM system.tables WHERE database = currentDatabase() AND name IN {names:Array(String)}',
                ['names' => $names],
            )->rows();
        } catch (Throwable $exception) {
            throw $this->withoutSql($exception);
        }

        $missing = array_diff($names, array_column($rows, 'name'));

        if ($missing !== []) {
            throw new ClickHouseException('Missing in ClickHouse: '.implode(', ', $missing).'.', self::UNKNOWN_TABLE, 'UNKNOWN_TABLE');
        }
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

    private function withoutSql(Throwable $exception): ClickHouseException
    {
        return new ClickHouseException(
            explode("\nIN:", $exception->getMessage(), 2)[0],
            $exception->getCode(),
            $this->errorName($exception),
        );
    }

    /**
     * ClickHouse quotes the value it could not parse, so nothing of the original message is kept.
     *
     * @param  string  $what  was tried
     */
    private function withoutMessage(string $what, Throwable $exception): ClickHouseException
    {
        $name = $this->errorName($exception);

        return new ClickHouseException(
            "{$what} failed with error {$exception->getCode()} (".($name ?? 'no ClickHouse error name').').',
            $exception->getCode(),
            $name,
        );
    }

    private function errorName(Throwable $exception): ?string
    {
        return $exception instanceof DatabaseException ? $exception->getClickHouseExceptionName() : null;
    }
}
