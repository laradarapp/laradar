<?php

declare(strict_types=1);

namespace App\Services\ClickHouse;

use ClickHouseDB\Client;
use ClickHouseDB\Exception\DatabaseException;
use ClickHouseDB\Transport\StreamWrite;
use RuntimeException;
use Throwable;

/**
 * The only code that talks to ClickHouse.
 */
final readonly class ClickHouse
{
    private Client $client;

    public function __construct(string $host, int $port, string $database, string $username, string $password)
    {
        $this->client = new Client(
            ['host' => $host, 'port' => $port, 'username' => $username, 'password' => $password],
            ['database' => $database],
        );
    }

    /**
     * Runs a statement that returns nothing, such as DDL.
     */
    public function statement(string $sql): void
    {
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
            .'max_partitions_per_insert_block = 0 FORMAT JSONEachRow';

        try {
            $this->client->streamWrite(new StreamWrite($stream), $sql);
        } catch (Throwable $exception) {
            throw $this->withoutRows($table, $exception);
        }
    }

    /**
     * Reads event rows. The scope's condition is added here, so no read is possible without one.
     *
     * The table, columns and clauses are part of the SQL: they must come from our own code, never from a
     * request.
     *
     * @param  list<string>  $columns
     * @return list<array<string, mixed>>
     */
    public function select(EventScope $scope, string $table, array $columns, string $clauses): array
    {
        $sql = 'SELECT '.implode(', ', $columns)." FROM {$table} "
            ."WHERE environment_uuid = {environment_uuid:UUID} {$clauses}";

        try {
            return $this->client->selectWithParams($sql, ['environment_uuid' => $scope->environmentUuid])->rows();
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
     */
    private function withoutRows(string $table, Throwable $exception): ClickHouseException
    {
        $name = $this->errorName($exception);

        return new ClickHouseException(
            "Insert into {$table} failed with error {$exception->getCode()} (".($name ?? 'no ClickHouse error name').').',
            $exception->getCode(),
            $name,
        );
    }

    private function errorName(Throwable $exception): ?string
    {
        return $exception instanceof DatabaseException ? $exception->getClickHouseExceptionName() : null;
    }
}
