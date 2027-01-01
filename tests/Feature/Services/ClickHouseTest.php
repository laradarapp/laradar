<?php

declare(strict_types=1);

use App\Actions\Events\ListLogsAction;
use App\DTOs\Events\TableQueryDto;
use App\Enums\Period;
use App\Models\Environment;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
use App\Services\ClickHouse\TeamEnvironmentsScope;
use ClickHouseDB\Exception\DatabaseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->clickHouse = app(ClickHouse::class);

    $this->clickHouse->statement(<<<'SQL'
        CREATE OR REPLACE TABLE clickhouse_service_test (id UInt32, value String)
        ENGINE = MergeTree ORDER BY id SETTINGS non_replicated_deduplication_window = 1000
        SQL);
});

it('stores values unchanged', function (): void {
    $values = [
        '{product}',
        '{x:UInt8}',
        ':id',
        "it's \"quoted\"",
        'back\\slash \\n',
        "line\nbreak\ttab",
        'naïve 日本語 🚀',
        '',
    ];

    $this->clickHouse->insert(
        'clickhouse_service_test',
        array_map(fn (int $id, string $value): array => ['id' => $id, 'value' => $value], array_keys($values), $values),
        (string) Str::uuid7(),
    );

    expect(array_column($this->clickHouseRows('SELECT value FROM clickhouse_service_test ORDER BY id'), 'value'))
        ->toBe($values);
});

it('stores rows once when the same token is sent twice', function (): void {
    $token = (string) Str::uuid7();
    $rows = [['id' => 1, 'value' => 'a'], ['id' => 2, 'value' => 'b']];

    $this->clickHouse->insert('clickhouse_service_test', $rows, $token);
    $this->clickHouse->insert('clickhouse_service_test', $rows, $token);

    expect($this->clickHouseRows('SELECT id FROM clickhouse_service_test'))->toHaveCount(2);

    $this->clickHouse->insert('clickhouse_service_test', $rows, (string) Str::uuid7());

    expect($this->clickHouseRows('SELECT id FROM clickhouse_service_test'))->toHaveCount(4);
});

it('stores an insert of more than 1 MB from a generator', function (): void {
    $rows = (function (): Generator {
        foreach (range(1, 1500) as $id) {
            yield ['id' => $id, 'value' => str_repeat('x', 1024)];
        }
    })();

    $this->clickHouse->insert('clickhouse_service_test', $rows, (string) Str::uuid7());

    expect($this->clickHouseRows('SELECT toUInt32(count()) AS rows, toUInt32(sum(length(value))) AS bytes FROM clickhouse_service_test'))
        ->toBe([['rows' => 1500, 'bytes' => 1500 * 1024]]);
});

it('stores the largest insert as a single block', function (): void {
    // With ClickHouse's defaults, this many rows become two blocks, and so two parts.
    $this->clickHouse->statement('SYSTEM STOP MERGES clickhouse_service_test');

    $rows = (function (): Generator {
        foreach (range(1, 1_500_000) as $id) {
            yield ['id' => $id, 'value' => ''];
        }
    })();

    $this->clickHouse->insert('clickhouse_service_test', $rows, (string) Str::uuid7());

    expect($this->clickHouseRows('SELECT toUInt32(count()) AS rows, toUInt32(uniqExact(_part)) AS parts FROM clickhouse_service_test'))
        ->toBe([['rows' => 1_500_000, 'parts' => 1]]);
});

// In this file, so that no two of these large inserts ever run at the same time.
it('stores the largest drain batch as a single block, and so does its summary', function (string $table, int $count, int $groups, Closure $row): void {
    $environmentUuid = (string) Str::uuid();
    $timestamp = now()->startOfHour()->format('Y-m-d H:i:s.u');

    $rows = function () use ($environmentUuid, $timestamp, $count, $row): Generator {
        for ($number = 0; $number < $count; $number++) {
            yield ['environment_uuid' => $environmentUuid, 'timestamp' => $timestamp, 'trace_id' => '', 'execution_id' => '', ...$row($number)];
        }
    };
    $token = Str::uuid7().":{$table}";

    $this->clickHouse->statement("SYSTEM STOP MERGES {$table}");
    $this->clickHouse->statement('SYSTEM STOP MERGES event_rollups');

    try {
        // The server is shared, and may be out of memory for a moment. Like the drainer, send the same insert again.
        retry(
            20,
            fn () => $this->clickHouse->insert($table, $rows(), $token),
            500,
            fn (Throwable $exception): bool => $exception->getCode() === 241,
        );

        expect($this->clickHouseRows(<<<SQL
            SELECT toUInt32(count()) AS rows, toUInt32(uniqExact(_part)) AS parts
            FROM {$table} WHERE environment_uuid = '{$environmentUuid}'
            SQL))->toBe([['rows' => $count, 'parts' => 1]])
            ->and($this->clickHouseRows(<<<SQL
                SELECT toUInt32(count()) AS rows, toUInt32(sum(r.events)) AS events, toUInt32(uniqExact(_part)) AS parts
                FROM event_rollups AS r WHERE environment_uuid = '{$environmentUuid}'
                SQL))->toBe([['rows' => $groups, 'events' => $count, 'parts' => 1]]);
    } finally {
        $this->clickHouse->statement("SYSTEM START MERGES {$table}");
        $this->clickHouse->statement('SYSTEM START MERGES event_rollups');
        $this->emptyTables($table, 'event_rollups');
    }
})->with([
    'the most records, of the smallest kind' => ['cache_events', 500_000, 1_000, fn (int $number): array => [
        'group_hash' => md5((string) ($number % 1_000)), 'event' => 'hit', 'key' => (string) ($number % 1_000),
    ]],
    'the most different queries' => ['query_events', 350_000, 350_000, fn (int $number): array => [
        'group_hash' => md5((string) $number), 'duration' => 1, 'sql' => "select {$number}", 'connection' => 'pgsql',
    ]],
]);

// In this file for the same reason.
it('lists the newest of many log lines', function (): void {
    $list = fn (Environment $environment, string $search, int $page): array => app(ListLogsAction::class)(
        EventScope::forEnvironment($environment),
        new TableQueryDto(Period::Day->window(30), $search, sort: 'time', descending: true, page: $page),
    );
    $now = now()->format('Y-m-d H:i:s');

    // Filled inside ClickHouse, in small blocks. The server is shared, and may be out of memory for a moment.
    // Each attempt has its own environment, because one that failed may leave rows.
    $fill = function () use ($now): Environment {
        $environment = Environment::factory()->create();
        $this->emptyTables('log_events');
        $this->clickHouse->statement(<<<SQL
            INSERT INTO log_events (environment_uuid, timestamp, execution_id, level, message, context)
            SELECT '{$environment->uuid}', toDateTime64('{$now}', 6, 'UTC') - toIntervalMillisecond(number * 100),
                   toString(number), 'info', concat('Line ', toString(number)), concat('{"text":"', randomPrintableASCII(500), '"}')
            FROM numbers(500000)
            SETTINGS max_threads = 1, max_block_size = 10000, min_insert_block_size_rows = 0, min_insert_block_size_bytes = 0
            SQL);

        return $environment;
    };

    // Merging lines that are deleted in a moment would take more memory than writing and reading them.
    $this->clickHouse->statement('SYSTEM STOP MERGES log_events');
    $this->clickHouse->statement('SYSTEM STOP MERGES event_rollups');

    try {
        $environment = retry(20, $fill, 500, fn (Throwable $exception): bool => $exception->getCode() === 241);

        foreach ([1, 10_000] as $page) {
            $result = $list($environment, '', $page);

            expect($result['total'])->toBe(500_000)
                ->and($result['rows'][0]['message'])->toBe('Line '.(($page - 1) * 25));
        }

        expect($list($environment, 'line 49999', 1)['total'])->toBe(11);
    } finally {
        $this->clickHouse->statement('SYSTEM START MERGES log_events');
        $this->clickHouse->statement('SYSTEM START MERGES event_rollups');
        $this->emptyTables('log_events', 'event_rollups');
    }
});

it('waits longer for the drainer than for a page', function (Closure $call, int $seconds): void {
    $client = (new ReflectionProperty(ClickHouse::class, 'client'))->getValue($this->clickHouse);
    $client->setTimeout(1);

    $call($this->clickHouse);

    expect($client->getTimeout())->toBe($seconds)
        ->and($client->getConnectTimeOut())->toBe(3.0);
})->with([
    'page read' => [
        fn (ClickHouse $clickHouse): array => $clickHouse->select(
            EventScope::forEnvironment(Environment::factory()->create()), 'request_events', ['path'], '',
        ),
        10,
    ],
    'insert' => [
        fn (ClickHouse $clickHouse) => $clickHouse->insert('clickhouse_service_test', [['id' => 1]], (string) Str::uuid7()),
        120,
    ],
    'ping' => [fn (ClickHouse $clickHouse) => $clickHouse->ping(), 10],
    'receipt lookup' => [fn (ClickHouse $clickHouse): array => $clickHouse->storedBatches([]), 120],
    'statement' => [fn (ClickHouse $clickHouse) => $clickHouse->statement('SELECT 1'), 120],
    'question about statements' => [fn (ClickHouse $clickHouse): array => $clickHouse->unfinishedStatements(), 120],
    'deletion from the summary' => [fn (ClickHouse $clickHouse) => $clickHouse->deleteSummary([(string) Str::uuid()], ['request'], [0], 'a'), 120],
]);

it('makes no request when there are no rows', function (): void {
    $unreachable = new ClickHouse('127.0.0.1', 1, 'laradar_test', 'default', '');

    $unreachable->insert('clickhouse_service_test', [], (string) Str::uuid7());
})->throwsNoExceptions();

it('never puts row data in an insert error', function (): void {
    $marker = 'MARKER-7f3a';

    try {
        $this->clickHouse->insert('clickhouse_service_test', [['id' => $marker, 'value' => $marker]], (string) Str::uuid7());
    } catch (ClickHouseException $exception) {
    }

    expect($exception ?? null)->toBeInstanceOf(ClickHouseException::class)
        ->and($exception->getMessage())->toContain('clickhouse_service_test')->not->toContain($marker)
        ->and((string) $exception)->not->toContain($marker)
        ->and($exception->getPrevious())->toBeNull()
        ->and($exception->getCode())->toBeGreaterThan(0)
        ->and($exception->errorName)->toMatch('/^[A-Z_]+$/');
});

it('reports a failed statement without repeating its sql', function (): void {
    try {
        $this->clickHouse->statement('TRUNCATE TABLE table_that_does_not_exist /* MARKER */');
    } catch (ClickHouseException $exception) {
    }

    expect($exception ?? null)->toBeInstanceOf(ClickHouseException::class)
        ->and($exception->getMessage())->toContain('table_that_does_not_exist')->not->toContain('MARKER')
        ->and($exception->getPrevious())->toBeNull()
        ->and($exception->errorName)->toBe('UNKNOWN_TABLE');
});

it('reports an unreachable server', function (): void {
    $unreachable = new ClickHouse('127.0.0.1', 1, 'laradar_test', 'default', '');

    $unreachable->insert('clickhouse_service_test', [['id' => 1, 'value' => 'a']], (string) Str::uuid7());
})->throws(ClickHouseException::class);

it('reads only the rows of the scoped environment', function (): void {
    [$own, $other] = Environment::factory()->count(2)->create();

    $row = fn (Environment $environment, string $path): array => [
        'environment_uuid' => $environment->uuid,
        'group_hash' => hash('xxh128', $path),
        'timestamp' => now()->format('Y-m-d H:i:s.u'),
        'path' => $path,
    ];

    $this->clickHouse->insert(
        'request_events',
        [$row($own, '/a'), $row($other, '/b'), $row($own, '/c')],
        Str::uuid7().':request_events',
    );

    $rows = $this->clickHouse->select(EventScope::forEnvironment($own), 'request_events', ['path'], 'ORDER BY path LIMIT 10');

    expect($rows)->toBe([['path' => '/a'], ['path' => '/c']]);
});

it('takes bound values for text, whatever they hold', function (string $text): void {
    $environment = Environment::factory()->create();

    $rows = $this->clickHouse->select(
        EventScope::forEnvironment($environment), '(SELECT toUUID({uuid:String}) AS environment_uuid)', ['{text:String} AS text'], '',
        ['text' => $text, 'uuid' => $environment->uuid],
    );

    expect($rows)->toBe([['text' => $text]]);
})->with([
    "' OR 1 = 1 --", '"; DROP TABLE request_events', '100%', 'a_b', 'back\\slash \\n \\\'', "tab\tline\nbreak", '{environment_uuid:UUID}',
    ':text', 'naïve 日本語 🚀', '&param_environment_uuid=1', ' ', '',
]);

it('takes the environment from the scope only', function (string $name): void {
    $scopes = [
        EventScope::forEnvironment(Environment::factory()->create()),
        TeamEnvironmentsScope::forUser(User::factory()->create()),
    ];

    foreach ($scopes as $scope) {
        expect(fn () => $this->clickHouse->select($scope, 'request_events', ['path'], '', [$name => (string) Str::uuid()]))
            ->toThrow(InvalidArgumentException::class);
    }
})->with(['environment_uuid', 'environment_uuids']);

it('reads nothing, and asks nobody, for a user without environments', function (): void {
    $unreachable = new ClickHouse('127.0.0.1', 1, 'laradar_test', 'default', '');

    expect($unreachable->select(TeamEnvironmentsScope::forUser(User::factory()->create()), 'request_events', ['count()'], ''))
        ->toBe([]);
});

it('reads only the scoped rows of a query in brackets', function (): void {
    [$own, $other] = Environment::factory()->count(2)->create();

    $rows = $this->clickHouse->select(
        EventScope::forEnvironment($own),
        "(SELECT arrayJoin([toUUID('{$own->uuid}'), toUUID('{$other->uuid}')]) AS environment_uuid) AS r",
        ['toString(r.environment_uuid) AS uuid'],
        '',
    );

    expect($rows)->toBe([['uuid' => $own->uuid]]);
});

it('reports a failed read', function (): void {
    $this->clickHouse->select(
        EventScope::forEnvironment(Environment::factory()->create()), 'table_that_does_not_exist', ['path'], '',
    );
})->throws(ClickHouseException::class, 'table_that_does_not_exist');

it('recognises data that ClickHouse refuses', function (int $code, array $changes): void {
    $environmentUuid = (string) Str::uuid();
    $row = fn (array $changes): array => [
        'environment_uuid' => $environmentUuid,
        'group_hash' => hash('xxh128', ''),
        'timestamp' => now()->format('Y-m-d H:i:s.u'),
        'status' => 200,
        ...$changes,
    ];

    try {
        $this->clickHouse->insert('request_events', [$row([]), $row($changes)], Str::uuid7().':request_events');
    } catch (ClickHouseException $exception) {
    }

    expect($exception ?? null)->toBeInstanceOf(ClickHouseException::class)
        ->and($exception->getCode())->toBe($code)
        ->and($exception->isBadData())->toBeTrue()
        ->and($this->clickHouseRows("SELECT status FROM request_events WHERE environment_uuid = '{$environmentUuid}'"))->toBe([]);
})->with([
    'number for a hash' => [26, ['group_hash' => 5]],
    'text for a number' => [27, ['status' => 'x']],
    'malformed time' => [41, ['timestamp' => 'x']],
    'negative number' => [72, ['status' => -1]],
    'long hash' => [131, ['group_hash' => str_repeat('a', 33)]],
    'malformed uuid' => [376, ['environment_uuid' => 'x']],
]);

it('recognises data that a view refuses', function (): void {
    $this->clickHouse->statement(<<<'SQL'
        CREATE MATERIALIZED VIEW IF NOT EXISTS clickhouse_service_test_view TO clickhouse_service_test AS
        SELECT toUInt32(path) AS id, '' AS value FROM request_events
        SQL);

    try {
        $this->clickHouse->insert('request_events', [[
            'environment_uuid' => (string) Str::uuid(),
            'group_hash' => hash('xxh128', ''),
            'timestamp' => now()->format('Y-m-d H:i:s.u'),
            'path' => 'x',
        ]], Str::uuid7().':request_events');
    } catch (ClickHouseException $exception) {
    } finally {
        $this->clickHouse->statement('DROP VIEW IF EXISTS clickhouse_service_test_view');
    }

    expect($exception ?? null)->toBeInstanceOf(ClickHouseException::class)
        ->and($exception->getCode())->toBe(6)
        ->and($exception->isBadData())->toBeTrue();
});

it('refuses rows with a column that the table lacks, and stores them under the same token once it has it', function (): void {
    $this->clickHouse->statement(<<<'SQL'
        CREATE OR REPLACE TABLE clickhouse_service_test_older (id UInt32)
        ENGINE = MergeTree ORDER BY id SETTINGS non_replicated_deduplication_window = 1000
        SQL);
    $token = (string) Str::uuid7();
    $insert = fn () => $this->clickHouse->insert('clickhouse_service_test_older', [['id' => 1], ['id' => 2, 'user' => '7']], $token);

    foreach ([1, 2] as $attempt) {
        $exception = null;

        try {
            $insert();
        } catch (ClickHouseException $exception) {
        }

        // Not bad data, so the drainer keeps the batch and tries again.
        expect([$exception?->getCode(), $exception?->errorName, $exception?->isBadData()])->toBe([117, 'INCORRECT_DATA', false]);
    }

    $this->clickHouse->statement('ALTER TABLE clickhouse_service_test_older ADD COLUMN user String');
    $insert();
    $insert();

    expect($this->clickHouseRows('SELECT id, user FROM clickhouse_service_test_older ORDER BY id'))
        ->toBe([['id' => 1, 'user' => ''], ['id' => 2, 'user' => '7']]);
});

it('does not take an outage or a missing table for bad data', function (int $code, Closure $call): void {
    try {
        $call($this->clickHouse);
    } catch (ClickHouseException $exception) {
    }

    expect($exception ?? null)->toBeInstanceOf(ClickHouseException::class)
        ->and($exception->getCode())->toBe($code)
        ->and($exception->isBadData())->toBeFalse();
})->with([
    'unknown table' => [60, fn (ClickHouse $clickHouse) => $clickHouse->insert('table_that_does_not_exist', [['id' => 1]], 'a')],
    'unknown database' => [81, fn () => (new ClickHouse(
        config('laradar.clickhouse.host'), config('laradar.clickhouse.port'), 'laradar_test_missing', 'default', '',
    ))->insert('clickhouse_service_test', [['id' => 1]], 'a')],
    'memory limit' => [241, fn (ClickHouse $clickHouse) => $clickHouse->statement(
        'INSERT INTO clickhouse_service_test SELECT number, toString(number) FROM numbers(1000000) ORDER BY rand() SETTINGS max_memory_usage = 1000000',
    )],
    // Curl's code for this is the same number as CANNOT_PARSE_TEXT.
    'unknown host' => [6, fn () => (new ClickHouse('laradar.invalid', 8123, 'laradar_test', 'default', ''))
        ->insert('clickhouse_service_test', [['id' => 1]], 'a')],
]);

it('finds the receipts of an environment, never those of another', function (): void {
    [$own, $other, $stored, $unknown] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid7(), (string) Str::uuid7()];

    $receipt = fn (string $environmentUuid, string $batchId): array => [
        'environment_uuid' => $environmentUuid,
        'batch_id' => $batchId,
        'event_count' => 1,
        'received_at' => now()->format('Y-m-d H:i:s.v'),
    ];
    // A replayed batch has two receipts.
    $this->clickHouse->insert('ingest_receipts', [$receipt($own, $stored), $receipt($own, $stored)], Str::uuid7().':ingest_receipts');

    expect($this->clickHouse->storedBatches([[$own, $stored], [$other, $stored], [$own, $unknown]]))->toBe([[$own, $stored]])
        ->and($this->clickHouse->storedBatches([[$other, $stored], [$own, $unknown]]))->toBe([]);

    // Both ids are known, but not together.
    $this->clickHouse->insert('ingest_receipts', [$receipt($other, $unknown)], Str::uuid7().':ingest_receipts');

    expect($this->clickHouse->storedBatches([[$other, $stored], [$own, $unknown]]))->toBe([]);
});

it('fails to ping a missing database or server', function (string $database, int $port): void {
    (new ClickHouse(config('laradar.clickhouse.host'), $port, $database, 'default', ''))->ping();
})->with([
    'missing database' => fn (): array => ['laradar_test_missing', config('laradar.clickhouse.port')],
    'no server' => ['laradar_test', 1],
])->throws(ClickHouseException::class);

it('never takes the error of anything but an insert for bad data', function (Closure $call): void {
    $this->watchClickHouse(fn () => throw DatabaseException::fromClickHouse('MARKER', 6, 'CANNOT_PARSE_TEXT'));

    try {
        $call(app(ClickHouse::class));
    } catch (ClickHouseException $exception) {
    }

    expect($exception ?? null)->toBeInstanceOf(ClickHouseException::class)
        ->and($exception->getCode())->toBe(6)
        ->and($exception->isBadData())->toBeFalse();
})->with([
    'look' => [fn (ClickHouse $clickHouse): array => $clickHouse->countEqual('request_events', [
        ['environment_uuid' => 'a', 'group_hash' => 'b', 'timestamp' => 'c', 'execution' => 'd'],
    ])],
    'receipts' => [fn (ClickHouse $clickHouse): array => $clickHouse->storedBatches([['a', 'b']])],
    'deletion' => [fn (ClickHouse $clickHouse) => $clickHouse->deleteSummary(['a'], ['request'], [0], 'b')],
    'rebuild' => [fn (ClickHouse $clickHouse) => $clickHouse->rebuildSummary('request_events_rollup', 'request_events', 'request', ['a'], [0], 'b')],
]);

it('knows the errors that a smaller statement may not meet', function (int $code, ?string $name, bool $expected): void {
    expect((new ClickHouseException('', $code, $name))->isTooLarge())->toBe($expected);
})->with([
    [159, 'TIMEOUT_EXCEEDED', true], [241, 'MEMORY_LIMIT_EXCEEDED', true], [CURLE_OPERATION_TIMEDOUT, null, true],
    [60, 'UNKNOWN_TABLE', false], [28, 'CANNOT_WRITE_TO_OSTREAM', false], [CURLE_COULDNT_CONNECT, null, false],
]);

it('names the drain batch in the id of its statements, and nothing in any other', function (): void {
    $client = $this->watchClickHouse();
    $clickHouse = app(ClickHouse::class);

    $clickHouse->insert('clickhouse_service_test', [['id' => 1]], 'a', 'drain-batch');
    $clickHouse->insert('clickhouse_service_test', [['id' => 1]], 'b', 'drain-batch');
    $clickHouse->insert('clickhouse_service_test', [['id' => 1]], 'c');
    $clickHouse->deleteSummary([(string) Str::uuid()], ['request'], [0], 'drain-batch');
    $clickHouse->today();

    $ids = array_column($client->sent, 'query_id');

    expect($ids[0])->toStartWith('laradar-drain:drain-batch:clickhouse_service_test:')->not->toBe($ids[1])
        ->and($ids[3])->toStartWith('laradar-drain:drain-batch:event_rollups:')
        ->and([$ids[2], $ids[4]])->toBe([null, null]);
});

it('counts equal events, and never sends the text of one', function (): void {
    $environmentUuid = (string) Str::uuid();
    $row = fn (int $daysAgo, string $executionId): array => [
        'environment_uuid' => $environmentUuid, 'group_hash' => md5('a'), 'execution_id' => $executionId,
        'timestamp' => now()->subDays($daysAgo)->startOfDay()->addMicroseconds(7)->format('Y-m-d H:i:s.u'),
    ];
    $event = fn (array $row): array => [...Arr::except($row, 'execution_id'), 'execution' => md5($row['execution_id'])];
    $this->clickHouse->insert('request_events', [
        $row(0, "it's"), $row(0, "it's"), $row(0, 'b'), ...array_map(fn (int $day): array => $row($day, 'c'), range(1, 9)),
    ], Str::uuid7().':request_events');
    $client = $this->watchClickHouse();

    expect(app(ClickHouse::class)->countEqual('request_events', [
        $event($row(0, 'b')), $event($row(0, "it's")), $event($row(0, 'c')), $event($row(1, 'c')), $event($row(10, 'c')),
    ]))->toBe([1, 2, 0, 1, 0])
        ->and(json_encode($client->sent[0]))->not->toContain("it's");
});
