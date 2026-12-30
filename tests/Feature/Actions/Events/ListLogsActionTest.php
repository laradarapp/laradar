<?php

declare(strict_types=1);

use App\Actions\Events\ListLogsAction;
use App\DTOs\Events\TableQueryDto;
use App\Enums\Period;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();

    $this->store = fn (array $lines) => app(ClickHouse::class)->insert('log_events', array_map(fn (array $line): array => [
        'environment_uuid' => $this->environment->uuid,
        'timestamp' => now()->format('Y-m-d H:i:s.u'),
        'execution_id' => 'execution',
        'level' => 'info',
        'message' => '',
        'context' => '{}',
        'execution_type' => 'request',
        'execution_name' => 'GET /items/{item}',
        ...$line,
    ], $lines), Str::uuid7().':log_events');

    $this->list = fn (array $query = [], Period $period = Period::Day): array => app(ListLogsAction::class)(
        EventScope::forEnvironment($this->environment),
        new TableQueryDto(...[
            'window' => $period->window(30), 'search' => '', 'sort' => 'time', 'descending' => true, 'page' => 1, ...$query,
        ]),
    );
});

it('shows a line as it was written', function (): void {
    ($this->store)([['level' => 'WARNING', 'message' => "Two\nlines", 'context' => '{"order":{"id":7}}']]);

    expect(($this->list)())->toBe(['rows' => [[
        'time' => now()->format('Y-m-d H:i:s.u'),
        'level' => 'WARNING',
        'message' => "Two\nlines",
        'context' => '{"order":{"id":7}}',
        'execution_type' => 'request',
        'execution_name' => 'GET /items/{item}',
    ]], 'total' => 1, 'page' => 1]);
});

it('lists lines by time in both directions, each once', function (Period $period): void {
    // Three lines at every moment, which only their text tells apart, in an order of its own.
    $lines = array_map(fn (int $number): array => [
        'timestamp' => now()->subSeconds(intdiv($number, 3))->format('Y-m-d H:i:s.u'),
        'message' => sprintf('Line %02d', 59 - $number),
    ], range(0, 59));
    shuffle($lines);
    ($this->store)($lines);

    $messages = fn (bool $descending): array => array_merge(...array_map(
        fn (int $page): array => array_column(($this->list)(['descending' => $descending, 'page' => $page], $period)['rows'], 'message'),
        [1, 2, 3],
    ));
    $expected = array_map(fn (int $number): string => sprintf('Line %02d', $number), range(59, 0));

    expect($messages(true))->toBe($expected)->and($messages(false))->toBe(array_reverse($expected));
})->with([Period::Hour, Period::Day]);

it('counts the lines of the period, with and without a search', function (Period $period): void {
    $outside = $period->window(30)->start - 1;
    ($this->store)([
        ...array_fill(0, 30, ['message' => 'Payment FAILED']),
        ...array_fill(0, 10, ['message' => 'Order placed', 'context' => '{"failed":1}']),
        ['message' => 'Payment failed long ago', 'timestamp' => gmdate('Y-m-d H:i:s', $outside)],
        ['message' => 'Payment failed in the future', 'timestamp' => gmdate('Y-m-d H:i:s', $period->window(30)->end())],
    ]);

    expect(($this->list)([], $period)['total'])->toBe(40)
        ->and(($this->list)(['search' => 'failed', 'page' => 2], $period))->toMatchArray(['total' => 30, 'page' => 2])
        ->and(($this->list)(['search' => 'failed', 'page' => 2], $period)['rows'])->toHaveCount(5)
        ->and(($this->list)(['search' => 'failed', 'page' => 3], $period)['page'])->toBe(1)
        ->and(($this->list)(['search' => '%'], $period))->toBe(['rows' => [], 'total' => 0, 'page' => 1]);
})->with([Period::Hour, Period::Day]);

it('lists the newest of many lines', function (): void {
    $now = now()->format('Y-m-d H:i:s');

    // Filled inside ClickHouse, in small blocks. The server is shared, and may be out of memory for a moment.
    $fill = function () use ($now): void {
        $this->emptyTables('log_events');
        app(ClickHouse::class)->statement(<<<SQL
            INSERT INTO log_events (environment_uuid, timestamp, execution_id, level, message, context)
            SELECT '{$this->environment->uuid}', toDateTime64('{$now}', 6, 'UTC') - toIntervalMillisecond(number * 100),
                   toString(number), 'info', concat('Line ', toString(number)), concat('{"text":"', randomPrintableASCII(500), '"}')
            FROM numbers(500000)
            SETTINGS max_threads = 1, max_block_size = 10000, min_insert_block_size_rows = 0, min_insert_block_size_bytes = 0
            SQL);
    };

    // Merging lines that are deleted in a moment would take more memory than writing and reading them.
    app(ClickHouse::class)->statement('SYSTEM STOP MERGES log_events');
    app(ClickHouse::class)->statement('SYSTEM STOP MERGES event_rollups');

    try {
        retry(20, $fill, 500, fn (Throwable $exception): bool => $exception->getCode() === 241);

        foreach ([1, 10_000] as $page) {
            $result = ($this->list)(['page' => $page]);

            expect($result['total'])->toBe(500_000)
                ->and($result['rows'][0]['message'])->toBe('Line '.(($page - 1) * 25));
        }

        expect(($this->list)(['search' => 'line 49999'])['total'])->toBe(11);
    } finally {
        app(ClickHouse::class)->statement('SYSTEM START MERGES log_events');
        app(ClickHouse::class)->statement('SYSTEM START MERGES event_rollups');
        $this->emptyTables('log_events', 'event_rollups');
    }
});

it('fails instead of returning nothing when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->list)();
})->throws(ClickHouseException::class);
