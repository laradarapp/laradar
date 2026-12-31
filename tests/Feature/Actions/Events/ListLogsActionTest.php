<?php

declare(strict_types=1);

use App\Actions\Events\ListLogsAction;
use App\DTOs\Events\TableQueryDto;
use App\Enums\Period;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\Definitions\LogDefinition;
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
        'execution' => 'execution',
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

it('lists and counts the lines of one level, however it is written', function (Period $period): void {
    ($this->store)([
        ...array_fill(0, 26, ['level' => 'error', 'message' => 'Payment failed']),
        ['level' => 'ERROR', 'message' => 'Payment lost'],
        // The summary counts these with the errors.
        ['level' => 'critical', 'message' => 'Payment failed'],
        ['level' => 'emergency'],
        ...array_fill(0, 3, ['level' => 'info', 'message' => 'Payment failed at first']),
        ['level' => 'verbose'],
        ['level' => 'error', 'timestamp' => gmdate('Y-m-d H:i:s', $period->window(30)->start - 1)],
    ]);
    $levels = fn (array $query): array => array_count_values(array_column(($this->list)($query, $period)['rows'], 'level'));

    expect(($this->list)(['level' => 'error'], $period))->toMatchArray(['total' => 27, 'page' => 1])
        ->and(($this->list)(['level' => 'error', 'page' => 2], $period)['rows'])->toHaveCount(2)
        ->and(($this->list)(['level' => 'error', 'page' => 3], $period))->toMatchArray(['total' => 27, 'page' => 1])
        ->and($levels(['level' => 'info']))->toBe(['info' => 3])
        ->and($levels(['level' => 'critical']))->toBe(['critical' => 1])
        ->and($levels(['level' => 'error', 'search' => 'lost']))->toBe(['ERROR' => 1])
        ->and(($this->list)(['level' => 'error', 'search' => 'FAILED'], $period)['total'])->toBe(26)
        ->and(($this->list)(['level' => 'debug'], $period))->toBe(['rows' => [], 'total' => 0, 'page' => 1])
        ->and(($this->list)([], $period)['total'])->toBe(33);
})->with([Period::Hour, Period::Day]);

it('tells every level from the others, in both orders', function (): void {
    ($this->store)(array_merge(...array_map(fn (string $level): array => [
        ['level' => $level, 'message' => 'new'],
        ['level' => strtoupper($level), 'message' => 'old', 'timestamp' => now()->subMinute()->format('Y-m-d H:i:s.u')],
    ], LogDefinition::LEVELS)));

    foreach (LogDefinition::LEVELS as $level) {
        $rows = fn (bool $descending): array => array_column(
            ($this->list)(['level' => $level, 'descending' => $descending])['rows'], 'message', 'level',
        );

        expect($rows(true))->toBe([$level => 'new', strtoupper($level) => 'old'])
            ->and($rows(false))->toBe([strtoupper($level) => 'old', $level => 'new']);
    }
});

it('fails instead of returning nothing when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->list)();
})->throws(ClickHouseException::class);
