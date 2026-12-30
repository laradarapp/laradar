<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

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
    storeRecords($this->environment, [
        ($this->line)(2, 'error', 'Payment <b>failed</b>', [
            'context' => (object) [
                'order_id' => 88_214, 'card.number' => '[redacted]', 'big' => 12_345_678_901_234_567,
                'payment' => ['amount' => 129.5, 'is_paid' => false, 'note' => null, 'items' => ['<script>', 2], 'none' => []],
            ],
            'execution_type' => 'request', 'execution_name' => 'POST /checkout',
        ]),
        ($this->line)(1, 'debug', 'Cache miss', ['context' => (object) []]),
    ]);

    $props = ($this->show)();

    expect($props['summary']['events'])->toBe(2)
        ->and(array_map(array_sum(...), $props['chart']['series']))->toBe(['info' => 1, 'warning' => 0, 'error' => 1])
        ->and($props['table']['rows'][0])->toMatchArray(['level' => 'debug', 'message' => 'Cache miss', 'context' => []])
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
            'execution_type' => 'request',
            'execution_name' => 'POST /checkout',
        ]);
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
