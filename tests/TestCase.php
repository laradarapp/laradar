<?php

declare(strict_types=1);

namespace Tests;

use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\FindMissingTablesAction;
use App\DTOs\Events\UnreadableRecordException;
use App\DTOs\Ingest\RepairPausesDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\BatchReader;
use App\Services\Spool\RecordDecoder;
use App\Services\Spool\SetAsideFile;
use App\Services\Spool\Spool;
use App\Services\Spool\SpoolStatus;
use ClickHouseDB\Client;
use Closure;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\ParallelTesting;
use PHPUnit\Framework\Assert;
use ReflectionClass;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    private const string DATABASE_PREFIX = 'laradar_test';

    private const string REFUSING_VIEW = 'refusing_test_view';

    /** The free space of the spool's disk. The suite must not depend on how full this machine's is. */
    public int|false $freeBytes = 1_000_000_000_000;

    private static bool $clickHouseIsReady = false;

    private bool $refusesRows = false;

    private ?string $refusingTable = null;

    private bool $hasIncompleteDatabase = false;

    private ?string $spoolPath = null;

    /**
     * RefreshDatabase wipes whatever it is pointed at, so the checks have to happen here, before any trait
     * is set up. A cached configuration would otherwise point the suite at a real database.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $this->guardDatabaseName('PostgreSQL', $app->make('db')->connection()->getDatabaseName());
        $this->useClickHouseTestDatabase($app);

        return $app;
    }

    /**
     * Reads directly, without the application's own service, so tests can check what was really stored.
     *
     * @return list<array<string, mixed>>
     */
    public function clickHouseRows(string $sql): array
    {
        return $this->clickHouseClient(config('laradar.clickhouse.database'))->select($sql)->rows();
    }

    /**
     * Every test has a spool of its own.
     */
    public function spoolPath(string $path = ''): string
    {
        $this->spoolPath ??= storage_path('framework/testing/spool-'.Str::uuid7());

        return rtrim("{$this->spoolPath}/{$path}", '/');
    }

    /**
     * A spool as the application makes it, on a disk with $freeBytes.
     */
    public function spool(?Closure $afterChange = null): Spool
    {
        return new Spool(
            config('laradar.spool.path'),
            minimumFreeBytes: (int) config('laradar.spool.min_free_bytes'),
            afterChange: $afterChange,
            freeBytes: fn (): int|false => $this->freeBytes,
        );
    }

    /**
     * A ClickHouse as the application makes it.
     */
    public function clickHouse(?Closure $afterStatement = null): ClickHouse
    {
        $config = config('laradar.clickhouse');

        return new ClickHouse($config['host'], $config['port'], $config['database'], $config['username'], $config['password'], $afterStatement);
    }

    /**
     * Makes the application use a client that keeps what it sends, and returns it.
     *
     * @param  Closure|null  $before  see WatchedClient::$before
     * @param  Closure|null  $afterStatement  see the constructor of ClickHouse
     */
    public function watchClickHouse(?Closure $before = null, ?Closure $afterStatement = null): WatchedClient
    {
        $config = config('laradar.clickhouse');
        $client = new WatchedClient(
            ['host' => $config['host'], 'port' => $config['port'], 'username' => $config['username'], 'password' => $config['password']],
            ['database' => $config['database']],
        );
        $client->before = $before;

        $class = new ReflectionClass(ClickHouse::class);
        $clickHouse = $class->newInstanceWithoutConstructor();
        $class->getProperty('client')->setValue($clickHouse, $client);
        $class->getProperty('afterStatement')->setValue($clickHouse, $afterStatement);
        $this->app->instance(ClickHouse::class, $clickHouse);

        return $client;
    }

    /**
     * The rows that a drainer makes of the readable records of a sealed directory.
     *
     * @param  string  $table  also ingest_receipts
     * @return list<array<string, int|string>>
     */
    public function batchRows(string $sealed, string $table): array
    {
        $sealedAt = (int) hexdec(substr(str_replace('-', '', basename($sealed)), 0, 12));
        $rows = [];

        foreach ($this->spool()->sources($sealed) as $source) {
            [$environmentUuid, $batchId] = $this->spool()->identify($source);
            $count = 0;

            foreach (app(BatchReader::class)->lines($source) as $line) {
                try {
                    $event = app(RecordDecoder::class)->decode($line, $environmentUuid, $sealedAt * 1_000);
                } catch (UnreadableRecordException) {
                    continue;
                }

                $count += $event === null ? 0 : 1;

                if ($event !== null && $event::table() === $table) {
                    $rows[] = $event->toRow();
                }
            }

            if ($table === 'ingest_receipts') {
                $rows[] = [
                    'environment_uuid' => $environmentUuid,
                    'batch_id' => $batchId,
                    'event_count' => $count,
                    'received_at' => gmdate('Y-m-d H:i:s', intdiv($sealedAt, 1_000)).sprintf('.%03d', $sealedAt % 1_000),
                ];
            }
        }

        return $rows;
    }

    /**
     * Leaves a table as a kill between an insert's token and its rows does: ClickHouse knows the token of the batch for these
     * days and answers that all is well, but the rows are absent. `DROP PART` cannot do this, because it forgets the token.
     *
     * @param  list<string>|null  $days  such as 2026-12-31, or all of the batch
     * @param  int  $number  2 for the token that follows that of the first attempt, and so on
     */
    public function rememberToken(string $sealed, string $table, ?array $days = null, int $number = 1): void
    {
        $column = $table === 'ingest_receipts' ? 'received_at' : 'timestamp';
        $dayOf = fn (array $row): string => substr((string) $row[$column], 0, 10);
        $rows = array_values(array_filter(
            $this->batchRows($sealed, $table),
            fn (array $row): bool => $days === null || in_array($dayOf($row), $days, true),
        ));
        $decoys = [];

        foreach ($rows as $row) {
            $decoys[$dayOf($row)] ??= [...$row, 'environment_uuid' => (string) Str::uuid()];
        }

        Assert::assertCount($days === null ? count($decoys) : count($days), $decoys, "The batch has no rows of {$table} on these days.");

        $token = basename($sealed).":{$table}".($number === 1 ? '' : ":{$number}");
        // The views do not note the token with this setting. Otherwise the drainer's own inserts would count each event once,
        // and a summary that is not made again would look right.
        $insert = fn (array $rows) => $this->clickHouseClient(config('laradar.clickhouse.database'))->write(
            "INSERT INTO {$table} SETTINGS insert_deduplication_token = '{$token}', async_insert = 0, "
                ."deduplicate_blocks_in_dependent_materialized_views = 0 FORMAT JSONEachRow\n"
                .implode("\n", array_map(json_encode(...), $rows)),
        );
        $insert(array_values($decoys));

        // ClickHouse runs the views even for rows that it takes for known, so these get an environment of their own.
        $probe = (string) Str::uuid();
        $insert(array_map(fn (array $row): array => [...$row, 'environment_uuid' => $probe], $rows));
        [$stored] = $this->clickHouseRows("SELECT toUInt32(count()) AS number FROM {$table} WHERE environment_uuid = '{$probe}'");

        Assert::assertSame(0, $stored['number'], "ClickHouse does not know the token {$token}.");
    }

    /**
     * Deletes the summary of an environment, and keeps its events.
     */
    public function loseSummary(string $environmentUuid): void
    {
        $this->clickHouseClient(config('laradar.clickhouse.database'))->write(
            "DELETE FROM event_rollups WHERE environment_uuid = '{$environmentUuid}' SETTINGS lightweight_deletes_sync = 1",
        );

        [$left] = $this->clickHouseRows("SELECT toUInt32(sum(events)) AS number FROM event_rollups WHERE environment_uuid = '{$environmentUuid}'");

        Assert::assertSame(0, $left['number']);
    }

    /**
     * Makes ClickHouse forget every deduplication token of some tables, as a power cut or many newer inserts do.
     */
    public function forgetTokens(string ...$tables): void
    {
        $client = $this->clickHouseClient(config('laradar.clickhouse.database'));

        foreach ($tables as $table) {
            $client->write("ALTER TABLE {$table} MODIFY SETTING non_replicated_deduplication_window = 0");
            $client->write(
                "ALTER TABLE {$table} MODIFY SETTING non_replicated_deduplication_window = ".($table === 'event_rollups' ? 14_000 : 1_000),
            );
        }
    }

    /**
     * Begins an insert that ends only when the returned connection is closed, and then stores nothing. ClickHouse shows it
     * as running, because more than 256 KB of it have arrived.
     *
     * @param  string  $sql  its statement up to FORMAT, which takes one column of text
     * @return resource
     */
    public function beginInsert(string $sql, string $queryId): mixed
    {
        $config = config('laradar.clickhouse');
        $connection = stream_socket_client("tcp://{$config['host']}:{$config['port']}");
        $url = '/?'.http_build_query(['database' => $config['database'], 'query' => "{$sql} FORMAT JSONEachRow", 'query_id' => $queryId]);
        $rows = str_repeat(json_encode(['text' => str_repeat('x', 1_000)])."\n", 1_000);

        fwrite($connection, "POST {$url} HTTP/1.1\r\nHost: laradar\r\nX-ClickHouse-User: {$config['username']}\r\n"
            ."X-ClickHouse-Key: {$config['password']}\r\nTransfer-Encoding: chunked\r\n\r\n");
        fwrite($connection, dechex(strlen($rows))."\r\n{$rows}\r\n");

        $this->waitUntilRunning($queryId, 1);

        return $connection;
    }

    /**
     * @param  resource  $connection  from beginInsert()
     */
    public function breakOffInsert(mixed $connection, string $queryId): void
    {
        fclose($connection);
        $this->waitUntilRunning($queryId, 0);
    }

    /**
     * @return list<string> the names in one directory of the spool, without quarantine/records itself, which
     *                      always exists
     */
    public function spoolFiles(string $directory): array
    {
        $paths = array_diff(glob($this->spoolPath("{$directory}/*")), [$this->spoolPath('quarantine/records')]);

        return array_values(array_map(basename(...), $paths));
    }

    /**
     * Accepts a batch as ingest does.
     *
     * @return array{string, string} its environment UUID and batch id
     */
    public function acceptBatch(string $content, ?string $environmentUuid = null, ?string $batchId = null): array
    {
        $environmentUuid ??= (string) Str::uuid();
        $batchId ??= (string) Str::uuid7();

        $body = fopen('php://memory', 'w+b');
        fwrite($body, $content);
        rewind($body);

        app(Spool::class)->accept($environmentUuid, $batchId, hash('sha256', $content), $body);

        return [$environmentUuid, $batchId];
    }

    /**
     * Puts records into quarantine as a drain batch that finished long ago left them.
     *
     * @param  list<array{int, string}>  $records  their line and bytes. Line 0 is a whole gzip batch
     * @return array{string, string} the environment UUID and batch id
     */
    public function setAsideRecords(array $records): array
    {
        app(Spool::class)->waiting(); // Creates the directories.

        $batch = [(string) Str::uuid(), (string) Str::uuid7()];
        $file = fopen($this->spoolPath('quarantine/records/'.implode('_', $batch).'.set-aside'), 'xb');

        foreach ($records as [$line, $data]) {
            app(SetAsideFile::class)->append($file, $line, 'Unknown to an older version.', $data);
        }

        fclose($file);

        return $batch;
    }

    /**
     * What ClickHouse holds of some environments. Counts are exact when the raw events, their hourly summary
     * and the receipts all say the same.
     *
     * @param  list<string>  $environmentUuids
     * @param  bool  $hasDuration  false for a type without one. Its durations must be 0, and the numbers that the
     *                             shared dataset gives its records are added up in their place
     * @return array{rows: int, duration: int, summarised_rows: int, summarised_duration: int, received: int, receipts: int}
     */
    public function storedFigures(array $environmentUuids, string $table = 'request_events', string $source = 'request', bool $hasDuration = true): array
    {
        $where = "WHERE environment_uuid IN ('".implode("', '", $environmentUuids)."')";

        [$raw] = $this->clickHouseRows("SELECT count() AS a, sum(duration) AS b FROM {$table} {$where}");
        [$summary] = $this->clickHouseRows("SELECT sum(events) AS a, sum(duration_sum) AS b FROM event_rollups {$where} AND source = '{$source}'");
        [$receipts] = $this->clickHouseRows("SELECT sum(event_count) AS a, count() AS b FROM ingest_receipts {$where}");

        if (! $hasDuration) {
            Assert::assertSame([0, 0], [(int) $raw['b'], (int) $summary['b']], "A row of {$table} has a duration.");

            [$raw['b']] = array_column($this->clickHouseRows("SELECT sum(toUInt64(trace_id)) AS b FROM {$table} {$where}"), 'b');
            $summary['b'] = $raw['b'];
        }

        return [
            'rows' => (int) $raw['a'],
            'duration' => (int) $raw['b'],
            'summarised_rows' => (int) $summary['a'],
            'summarised_duration' => (int) $summary['b'],
            'received' => (int) $receipts['a'],
            'receipts' => (int) $receipts['b'],
        ];
    }

    /**
     * What ClickHouse holds of one environment in every table and for every source of the summary. Names without rows
     * are absent.
     *
     * @return array{rows: array<string, int>, summarised: array<string, int>, received: int, receipts: int}
     */
    public function everythingStored(string $environmentUuid): array
    {
        $where = "WHERE environment_uuid = '{$environmentUuid}'";
        $counts = fn (string $sql): array => array_map(intval(...), array_column($this->clickHouseRows($sql), 'number', 'name'));

        $rows = $counts(implode(' UNION ALL ', array_map(
            // The names of a user collapse into one row at any time.
            fn (string $table): string => "SELECT '{$table}' AS name, count() AS number FROM {$table} "
                .($table === 'user_details' ? 'FINAL ' : '').$where,
            [
                'request_events', 'query_events', 'outgoing_request_events', 'exception_events', 'cache_events',
                'log_events', 'queued_job_events', 'job_attempt_events', 'command_events', 'scheduled_task_events',
                'mail_events', 'notification_events', 'user_details',
            ],
        )));
        $summarised = $counts("SELECT source AS name, sum(events) AS number FROM event_rollups {$where} GROUP BY source");
        ksort($rows);
        ksort($summarised);

        [$receipts] = $this->clickHouseRows("SELECT sum(event_count) AS a, count() AS b FROM ingest_receipts {$where}");

        return [
            'rows' => array_filter($rows),
            'summarised' => array_filter($summarised),
            'received' => (int) $receipts['a'],
            'receipts' => (int) $receipts['b'],
        ];
    }

    /**
     * Empties tables of this worker's own test database, after a test that filled hundreds of partitions or stored a
     * great many rows. So many partitions would slow every later change of a TTL.
     */
    public function emptyTables(string ...$tables): void
    {
        foreach ($tables as $table) {
            $this->clickHouseClient(config('laradar.clickhouse.database'))->write("TRUNCATE TABLE {$table}");
        }
    }

    /**
     * Makes ClickHouse refuse, as bad data, every insert into a table that has a row meeting the condition. Ends with
     * acceptAllRows() or the test.
     *
     * @param  bool  $storesThem  the error comes from a view, so the rows themselves are stored. Otherwise nothing is
     */
    public function refuseRows(string $table, string $condition, bool $storesThem = true): void
    {
        if (! $storesThem) {
            $this->refusingTable = $table;
            $this->clickHouseClient(config('laradar.clickhouse.database'))->write(
                "ALTER TABLE {$table} ADD CONSTRAINT ".self::REFUSING_VIEW
                    ." CHECK if({$condition}, toUInt8(concat('x', toString(environment_uuid))), 1)",
            );

            return;
        }

        $this->refusesRows = true;
        $this->clickHouseClient(config('laradar.clickhouse.database'))->write(
            'CREATE MATERIALIZED VIEW '.self::REFUSING_VIEW.' ENGINE = Null AS '
            ."SELECT toUInt32(concat('x', toString(environment_uuid))) AS number FROM {$table} WHERE {$condition}",
        );
    }

    public function acceptAllRows(): void
    {
        if ($this->refusingTable !== null) {
            $this->clickHouseClient(config('laradar.clickhouse.database'))->write(
                "ALTER TABLE {$this->refusingTable} DROP CONSTRAINT IF EXISTS ".self::REFUSING_VIEW,
            );
            $this->refusingTable = null;
        }

        $this->clickHouseClient(config('laradar.clickhouse.database'))->write('DROP VIEW IF EXISTS '.self::REFUSING_VIEW.' SYNC');
        $this->refusesRows = false;
    }

    /**
     * A ClickHouse that has every table and view of Laradar but some, in a database that ends with the test. They are
     * only names, without the real columns.
     */
    public function incompleteClickHouse(string ...$missing): ClickHouse
    {
        $this->dropIncompleteDatabase(); // A run that was killed may have left it behind.
        $this->hasIncompleteDatabase = true;

        $database = $this->incompleteDatabase();
        $client = $this->clickHouseClient('default');
        $client->write("CREATE DATABASE {$database}");

        foreach (array_diff([...array_keys(ApplyRetentionAction::TABLES), 'ingest_receipts'], $missing) as $table) {
            $client->write("CREATE TABLE {$database}.{$table} (id UInt8) ENGINE = Memory");
        }

        foreach (array_diff(FindMissingTablesAction::VIEWS, $missing) as $view) {
            $client->write("CREATE VIEW {$database}.{$view} AS SELECT 1 AS id");
        }

        $config = config('laradar.clickhouse');

        return new ClickHouse($config['host'], $config['port'], $database, $config['username'], $config['password']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['laradar.spool.path' => $this->spoolPath(), 'laradar.spool.min_free_bytes' => 0]);

        // Around what the application makes, so that it still refuses a wrong setting. Also after forgetInstance().
        $this->app->extend(Spool::class, fn (): Spool => $this->spool());
        $this->app->extend(SpoolStatus::class, fn (): SpoolStatus => new SpoolStatus(
            config('laradar.spool.path'), freeBytes: fn (): int|false => $this->freeBytes,
        ));
        // ClickHouse is never frozen here, so two answers need no time between them. Without a pause at all, the questions
        // about a deletion would use up the ports of this machine.
        $this->app->instance(RepairPausesDto::class, new RepairPausesDto(betweenAnswers: 0, whileDeleting: [0.02]));
    }

    protected function tearDown(): void
    {
        if ($this->refusesRows || $this->refusingTable !== null) {
            $this->acceptAllRows();
        }

        if ($this->hasIncompleteDatabase) {
            $this->dropIncompleteDatabase();
        }

        File::deleteDirectory($this->spoolPath());

        parent::tearDown();
    }

    /**
     * Gives each parallel worker its own database, named like Laravel's PostgreSQL ones, and empties it once
     * per process. Tests in one process use random environment UUIDs, so they never share rows.
     */
    private function useClickHouseTestDatabase(Application $app): void
    {
        $config = $app->make('config');
        $database = $config->get('laradar.clickhouse.database');

        if ($token = $app->make(ParallelTesting::class)->token()) {
            $database .= "_test_{$token}";
        }

        $this->guardDatabaseName('ClickHouse', $database);

        $config->set('laradar.clickhouse.database', $database);

        if (self::$clickHouseIsReady) {
            return;
        }

        // ClickHouse refuses any query bound to a database that does not exist yet.
        $client = $this->clickHouseClient('default', $config->get('laradar.clickhouse'));
        $client->write("CREATE DATABASE IF NOT EXISTS {$database}");

        // A run that was killed may have left it behind.
        $client->write("DROP VIEW IF EXISTS {$database}.".self::REFUSING_VIEW.' SYNC');

        $tables = $client->select(
            "SELECT name, position(create_table_query, '".self::REFUSING_VIEW."') > 0 AS refuses
            FROM system.tables WHERE database = '{$database}' AND engine LIKE '%MergeTree'",
        )->rows();

        foreach ($tables as $table) {
            if ($table['refuses']) {
                $client->write("ALTER TABLE {$database}.`{$table['name']}` DROP CONSTRAINT ".self::REFUSING_VIEW);
            }

            $client->write("TRUNCATE TABLE {$database}.`{$table['name']}`");
        }

        self::$clickHouseIsReady = true;
    }

    private function waitUntilRunning(string $queryId, int $expected): void
    {
        $giveUpAt = microtime(true) + 20;

        do {
            usleep(5_000);
            [$running] = $this->clickHouseRows("SELECT toUInt32(count()) AS number FROM system.processes WHERE query_id = '{$queryId}'");
        } while ($running['number'] !== $expected && microtime(true) < $giveUpAt);

        Assert::assertSame($expected, $running['number']);
    }

    private function incompleteDatabase(): string
    {
        $database = config('laradar.clickhouse.database').'_incomplete';
        $this->guardDatabaseName('ClickHouse', $database);

        return $database;
    }

    private function dropIncompleteDatabase(): void
    {
        $this->clickHouseClient('default')->write("DROP DATABASE IF EXISTS {$this->incompleteDatabase()} SYNC");
        $this->hasIncompleteDatabase = false;
    }

    /**
     * @param  array<string, mixed>|null  $config
     */
    private function clickHouseClient(string $database, ?array $config = null): Client
    {
        $config ??= config('laradar.clickhouse');

        $client = new Client(
            ['host' => $config['host'], 'port' => $config['port'], 'username' => $config['username'], 'password' => $config['password']],
            ['database' => $database],
        );
        // Emptying the tables of an earlier run can wait for its merges longer than the client's 20 seconds.
        $client->setTimeout(120);

        return $client;
    }

    private function guardDatabaseName(string $server, string $name): void
    {
        if (! str_starts_with($name, self::DATABASE_PREFIX)) {
            throw new RuntimeException(sprintf(
                'Refusing to run tests against the %s database "%s": its name must start with "%s".',
                $server,
                $name,
                self::DATABASE_PREFIX,
            ));
        }
    }
}
