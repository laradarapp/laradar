<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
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
    'statement' => [fn (ClickHouse $clickHouse) => $clickHouse->statement('SELECT 1'), 120],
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

it('reports a failed read', function (): void {
    $this->clickHouse->select(
        EventScope::forEnvironment(Environment::factory()->create()), 'table_that_does_not_exist', ['path'], '',
    );
})->throws(ClickHouseException::class, 'table_that_does_not_exist');
