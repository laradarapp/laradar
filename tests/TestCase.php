<?php

declare(strict_types=1);

namespace Tests;

use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\FindMissingTablesAction;
use App\Services\ClickHouse\ClickHouse;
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
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    private const string DATABASE_PREFIX = 'laradar_test';

    private const string REFUSING_VIEW = 'refusing_test_view';

    /** The free space of the spool's disk. The suite must not depend on how full this machine's is. */
    public int|false $freeBytes = 1_000_000_000_000;

    private static bool $clickHouseIsReady = false;

    private bool $refusesRows = false;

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
     * Makes ClickHouse refuse, as bad data, every insert into a table that has a row meeting the condition. The
     * error comes from a view, so the rows themselves are stored. Ends with acceptAllRows() or the test.
     */
    public function refuseRows(string $table, string $condition): void
    {
        $this->refusesRows = true;
        $this->clickHouseClient(config('laradar.clickhouse.database'))->write(
            'CREATE MATERIALIZED VIEW '.self::REFUSING_VIEW.' ENGINE = Null AS '
            ."SELECT toUInt32(concat('x', toString(environment_uuid))) AS number FROM {$table} WHERE {$condition}",
        );
    }

    public function acceptAllRows(): void
    {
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
    }

    protected function tearDown(): void
    {
        if ($this->refusesRows) {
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
            "SELECT name FROM system.tables WHERE database = '{$database}' AND engine LIKE '%MergeTree'",
        )->rows();

        foreach ($tables as $table) {
            $client->write("TRUNCATE TABLE {$database}.`{$table['name']}`");
        }

        self::$clickHouseIsReady = true;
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
