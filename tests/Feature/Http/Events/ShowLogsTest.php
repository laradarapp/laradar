<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->freezeTime();
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->line = fn (int $secondsAgo, string $level, string $message, array $changes = []): string => eventRecord('log', [
        'timestamp' => (int) now()->subSeconds($secondsAgo)->getPreciseTimestamp(6),
        'level' => $level, 'message' => $message, ...$changes,
    ]);
    $this->show = fn (string $query = ''): array => eventPage($this->user, "/environments/{$this->environment->uuid}/logs{$query}");
});

it('shows each line with its context and what it was written during', function (): void {
    [$id, $old] = [(string) Str::uuid7(now()), (string) Str::uuid7(now()->subDays(93))];
    storeRecords($this->environment, [
        ($this->line)(2, 'error', 'Payment <b>failed</b>', [
            'context' => (object) [
                'order_id' => 88_214, 'card.number' => '[redacted]', 'big' => 12_345_678_901_234_567,
                'payment' => ['amount' => 129.5, 'is_paid' => false, 'note' => null, 'items' => ['<script>', 2], 'none' => []],
            ],
            'execution_type' => 'request', 'execution_name' => 'POST /checkout', 'execution_id' => $id,
        ]),
        ($this->line)(1, 'debug', 'Cache miss', ['context' => (object) [], 'execution_id' => $old]),
    ]);

    $props = ($this->show)();

    expect($props['summary']['events'])->toBe(2)
        ->and(array_map(array_sum(...), $props['chart']['series']))->toBe(['info' => 1, 'warning' => 0, 'error' => 1])
        ->and($props['table']['rows'][0])->toMatchArray(['level' => 'debug', 'message' => 'Cache miss', 'context' => [], 'execution' => null])
        ->and($props['table']['rows'][1])->toBe([
            'time' => now()->subSeconds(2)->format('Y-m-d\TH:i:s.u\Z'),
            'level' => 'error',
            'message' => 'Payment <b>failed</b>',
            'context' => [
                ['key' => 'order_id', 'value' => '88214'],
                ['key' => 'card.number', 'value' => '[redacted]'],
                ['key' => 'big', 'value' => '12345678901234567'],
                ['key' => 'payment.amount', 'value' => '129.5'],
                ['key' => 'payment.is_paid', 'value' => 'false'],
                ['key' => 'payment.note', 'value' => 'null'],
                ['key' => 'payment.items.0', 'value' => '<script>'],
                ['key' => 'payment.items.1', 'value' => '2'],
                ['key' => 'payment.none', 'value' => '[]'],
            ],
            'context_is_cut' => false,
            'execution' => $id,
            'execution_type' => 'request',
            'execution_name' => 'POST /checkout',
        ]);
});

it('shows a context whatever PHP makes of it', function (): void {
    storeRecords($this->environment, [str_replace(
        '"CONTEXT"',
        '{"\u0000App\\\\User\u0000name":{"\u0000*\u0000id":7},"empty":{},"list":[],"":"unnamed","long":12345678901234567890,"huge":1e999,"text":"a\u0000b \\\\u0000 \\"\u0000"}',
        ($this->line)(1, 'info', 'An object', ['context' => 'CONTEXT']),
    )]);

    expect(($this->show)()['table']['rows'][0]['context'])->toBe([
        ['key' => '␀App\\User␀name.␀*␀id', 'value' => '7'],
        ['key' => 'empty', 'value' => '{}'],
        ['key' => 'list', 'value' => '[]'],
        ['key' => '', 'value' => 'unnamed'],
        ['key' => 'long', 'value' => '12345678901234567890'],
        ['key' => 'huge', 'value' => 'INF'],
        ['key' => 'text', 'value' => 'a␀b \\u0000 "␀'],
    ]);
});

it('shows the beginning of a context that is too long, and says so', function (array $context, int $entries, string $lastKey, int $lastValueBytes, bool $isCut): void {
    storeRecords($this->environment, [($this->line)(1, 'info', 'Long', ['context' => $context])]);

    [$row] = ($this->show)()['table']['rows'];

    expect($row['context'])->toHaveCount($entries)
        ->and(array_last($row['context'])['key'])->toBe($lastKey)
        ->and(strlen(array_last($row['context'])['value']))->toBe($lastValueBytes)
        ->and($row['context_is_cut'])->toBe($isCut);
})->with([
    'the most entries' => [['a' => range(1, 1_000)], 1_000, 'a.999', 4, false],
    'one entry more' => [['a' => range(1, 1_001)], 1_000, 'a.999', 4, true],
    'the most bytes' => [['a' => str_repeat('x', 65_535)], 1, 'a', 65_535, false],
    'one byte more' => [['a' => str_repeat('x', 65_536)], 1, 'a', 65_535, true],
    // 65,534 bytes are left for the last, which ends between two characters.
    'a long text after another entry' => [['a' => '', 'b' => str_repeat('€', 30_000)], 2, 'b', 65_532, true],
    'a long key over many values' => [[str_repeat('k', 2_000) => range(1, 40_000)], 33, str_repeat('k', 1_395), 0, true],
    'a key that is too long' => [[str_repeat('k', 70_000) => ['a' => ['b' => 1]]], 1, str_repeat('k', 65_536), 0, true],
]);

it('shows a context that was sent as a list', function (): void {
    storeRecords($this->environment, [
        str_replace('"CONTEXT"', '["first",{"id":7},{}]', ($this->line)(1, 'info', 'A list', ['context' => 'CONTEXT'])),
        ($this->line)(2, 'info', 'An empty list', ['context' => []]),
    ]);

    expect(array_column(($this->show)()['table']['rows'], 'context', 'message'))->toEqual([
        'A list' => [
            ['key' => 'list.0', 'value' => 'first'],
            ['key' => 'list.1.id', 'value' => '7'],
            ['key' => 'list.2', 'value' => '{}'],
        ],
        'An empty list' => [],
    ]);
});

it('does not take a context that cannot be read for an empty one', function (): void {
    app(ClickHouse::class)->insert('log_events', [[
        'environment_uuid' => $this->environment->uuid, 'timestamp' => now()->format('Y-m-d H:i:s.u'), 'context' => '{"cut',
    ]], Str::uuid7().':log_events');

    expect(($this->show)()['table']['rows'][0]['context'])->toBeNull();
});

it('searches messages, in both orders and across pages', function (): void {
    storeRecords($this->environment, [
        ...array_map(fn (int $number): string => ($this->line)($number, 'info', "Order {$number} placed"), range(1, 27)),
        ($this->line)(0, 'warning', 'Something else'),
    ]);
    $messages = fn (string $query): array => array_column(($this->show)($query)['table']['rows'], 'message');

    expect(array_slice($messages('?search=ORDER'), 0, 2))->toBe(['Order 1 placed', 'Order 2 placed'])
        ->and(array_slice($messages('?search=ORDER&direction=asc&sort=time'), 0, 2))->toBe(['Order 27 placed', 'Order 26 placed'])
        ->and($messages('?search=ORDER&page=2'))->toBe(['Order 26 placed', 'Order 27 placed'])
        ->and(($this->show)('?search=ORDER')['table']['total'])->toBe(27);
});

it('lists the lines of one level, and leaves the figures and the chart as they are', function (): void {
    storeRecords($this->environment, [
        ...array_map(fn (int $number): string => ($this->line)($number, 'info', "Order {$number} placed"), range(1, 26)),
        ($this->line)(30, 'ERROR', 'Order 30 refused'),
        ($this->line)(31, 'error', 'Payment lost'),
        ($this->line)(32, 'critical', 'Order 32 refused'),
    ]);
    $all = ($this->show)();
    $errors = ($this->show)('?level=error');

    expect($all['levels'])->toBe(['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'])
        ->and($errors['query']['level'])->toBe('error')
        ->and(array_column($errors['table']['rows'], 'message'))->toBe(['Order 30 refused', 'Payment lost'])
        ->and($errors['table']['total'])->toBe(2)
        ->and($errors['summary'])->toBe($all['summary'])
        ->and($errors['chart'])->toBe($all['chart'])
        ->and(($this->show)('?level=info&page=2')['table'])->toMatchArray(['total' => 26, 'page' => 2])
        ->and(($this->show)('?level=error&search=order')['table']['total'])->toBe(1)
        ->and(($this->show)('?level=debug')['table'])->toMatchArray(['rows' => [], 'total' => 0]);
});

it('shows every line for a level that it does not know', function (string $query): void {
    storeRecords($this->environment, [($this->line)(1, 'info', 'One'), ($this->line)(2, 'verbose', 'Two')]);

    $props = ($this->show)($query);

    expect($props['query']['level'])->toBeNull()->and($props['table']['total'])->toBe(2);
})->with(['', '?level=', '?level=verbose', '?level=fatal', '?level=ERROR', '?level[]=error', '?level=%FF']);
