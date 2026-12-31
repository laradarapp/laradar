<?php

declare(strict_types=1);

use App\DTOs\Events\EventDto;
use App\DTOs\Events\RequestEventDto;
use App\DTOs\Events\UnreadableRecordException;
use App\Services\Spool\RecordDecoder;
use Illuminate\Support\Arr;

beforeEach(function (): void {
    $this->environmentUuid = '0b8f7a52-6f0e-4c39-9d52-2f1f0a8f4c11';
    $this->sealedAt = 1_798_539_305_000_000;
    $this->record = json_decode(formatFixture('chunk-no-final-newline.ndjson'), true);

    $this->decodeLine = fn (string $line, ?string $table = null): ?EventDto => app(RecordDecoder::class)
        ->decode($line, $this->environmentUuid, $this->sealedAt, $table);

    $this->decode = fn (array $changes): ?EventDto => ($this->decodeLine)(json_encode([...$this->record, ...$changes]));
});

it('decodes every record of the golden batch', function (): void {
    foreach (explode("\n", trim(formatFixture('batch.ndjson'))) as $line) {
        expect(($this->decodeLine)($line)->toRow())
            ->toBe(RequestEventDto::fromRecord($this->environmentUuid, json_decode($line, true), $line)->toRow());
    }
});

it('decodes a record of every type', function (): void {
    $rows = array_map(function (string $line): array {
        $event = ($this->decodeLine)($line);

        return [$event::table() => $event->toRow()];
    }, explode("\n", trim(formatFixture('chunk-all-types.ndjson'))));

    $common = fn (string $microseconds, ?string $group): array => [
        'environment_uuid' => $this->environmentUuid,
        ...($group === null ? [] : ['group_hash' => hash('xxh128', $group)]),
        'timestamp' => "2026-12-29 10:15:10.{$microseconds}",
        'trace_id' => '01a2c14b-f42b-7c31-9e0b-5d2f7a4486c1',
        'execution_id' => '01a2c14b-f42b-73d8-b14a-e60c95b2f73d',
    ];
    $caller = ['execution_type' => 'request', 'execution_name' => 'POST /orders'];
    // Exactly as the line has them.
    preg_match('/"frames":(\[.*?\])/', formatFixture('chunk-all-types.ndjson'), $matches);
    $frames = $matches[1];

    expect($frames)->toContain('"file":"app/Actions/PlaceOrder.php","line":42,')
        ->and($rows)->toBe([
            ['cache_events' => [...$common('127666', 'products:featured'), 'event' => 'hit', 'key' => 'products:featured', ...$caller]],
            ['query_events' => [
                ...$common('129576', "select * from \"products\" where \"id\" in (?)\0pgsql"),
                'duration' => 1_840, 'sql' => 'select * from "products" where "id" in (?)', 'connection' => 'pgsql', ...$caller,
            ]],
            ['outgoing_request_events' => [
                ...$common('132491', 'stock.example.com'), 'duration' => 84_210, 'host' => 'stock.example.com', 'status' => 200, ...$caller,
            ]],
            ['log_events' => [
                ...$common('217336', null),
                'level' => 'info', 'message' => 'Stock checked', 'context' => '{}',
                'execution_type' => 'request', 'execution_name' => 'POST /orders',
            ]],
            ['outgoing_request_events' => [
                ...$common('217866', 'payments.example.com'), 'duration' => 30_127, 'host' => 'payments.example.com', 'status' => 0,
                'execution_type' => '', 'execution_name' => '',
            ]],
            ['log_events' => [
                ...$common('248446', null),
                'level' => 'warning', 'message' => 'Payment for Zoë delayed',
                'context' => '{"customer":"Zoë Müller","payment":{"card_number":"[redacted]","amount":129.5}}',
                'execution_type' => 'request', 'execution_name' => 'POST /orders',
            ]],
            ['exception_events' => [
                ...$common('251796', "Illuminate\\Database\\UniqueConstraintViolationException\0app/Actions/PlaceOrder.php\x0042"),
                'user' => '1207',
                'class' => 'Illuminate\Database\UniqueConstraintViolationException',
                'message' => 'SQLSTATE[23505] insert into "orders" ("number", "user_id") values (?, ?)',
                'file' => 'app/Actions/PlaceOrder.php', 'line' => 42, 'handled' => 1,
                'frames' => $frames, ...$caller,
            ]],
            ['request_events' => [
                ...$common('123456', "POST\0\0/orders"),
                'user' => '1207', 'duration' => 131_502, 'method' => 'POST', 'domain' => '', 'path' => '/orders', 'status' => 201,
                'server' => 'web-1',
            ]],
            ['user_details' => [
                'environment_uuid' => $this->environmentUuid,
                'user_id' => '1207', 'name' => 'Zoë Müller', 'username' => 'zoe@example.com', 'missing' => 0,
                'timestamp' => '2026-12-29 10:15:10.254958',
            ]],
        ]);
});

it('decodes a record of every type of background work', function (): void {
    // The first of each type that the other sample does not have.
    $rows = [];

    foreach (explode("\n", trim(formatFixture('chunk-background.ndjson'))) as $line) {
        $event = ($this->decodeLine)($line);
        $rows[$event::table()] ??= Arr::except($event->toRow(), ['environment_uuid', 'timestamp', 'trace_id', 'execution_id']);
    }

    $job = [
        'job_id' => '7f0f3f1e-4b0c-4d1b-9a55-2f6f0f1f7c11', 'class' => 'App\Jobs\ChargeCustomer', 'queue' => 'payments',
    ];

    $caller = ['execution_type' => 'job', 'execution_name' => 'App\Jobs\ChargeCustomer'];

    expect(Arr::except($rows, ['exception_events', 'log_events']))->toBe([
        'queued_job_events' => [
            'group_hash' => hash('xxh128', "App\\Jobs\\ChargeCustomer\0payments"), ...$job, 'execution_type' => 'request', 'execution_name' => 'POST /orders',
        ],
        'job_attempt_events' => [
            'group_hash' => hash('xxh128', "App\\Jobs\\ChargeCustomer\0payments"),
            'duration' => 1_204_417, ...$job, 'outcome' => 'released', 'attempt' => 1, 'server' => 'worker-1', ...$caller,
        ],
        'mail_events' => [
            'group_hash' => hash('xxh128', 'App\Mail\ReceiptMail'), 'duration' => 182_604, 'class' => 'App\Mail\ReceiptMail',
            ...$caller,
        ],
        'notification_events' => [
            'group_hash' => hash('xxh128', "App\\Notifications\\PaymentReceived\0slack"),
            'duration' => 94_311, 'class' => 'App\Notifications\PaymentReceived', 'channel' => 'slack', ...$caller,
        ],
        'command_events' => [
            'group_hash' => hash('xxh128', 'orders:export'),
            'duration' => 2_417_930, 'name' => 'orders:export', 'outcome' => 'successful', 'server' => 'worker-1',
        ],
        'scheduled_task_events' => [
            'group_hash' => hash('xxh128', "tokens:prune\x000 3 * * *"), 'duration' => 388_102, 'is_timed' => 1,
            'name' => 'tokens:prune', 'expression' => '0 3 * * *', 'outcome' => 'processed', 'server' => 'worker-1',
        ],
    ]);
});

it('reads no field of a record of another table', function (): void {
    $broken = '{"v":1,"type":"query"}';

    expect(($this->decodeLine)($broken, 'request_events'))->toBeNull()
        ->and(fn () => ($this->decodeLine)($broken, 'query_events'))->toThrow(UnreadableRecordException::class);
});

it('refuses a line that is no JSON object, without quoting it', function (string $line): void {
    expect(fn () => ($this->decodeLine)($line))->toThrow(function (UnreadableRecordException $exception): void {
        expect($exception->getMessage())->toBe('The line is not a JSON object.');
    });
})->with(['{"a":"marker"', '"marker"', '5', 'null', "{\"a\":\"\xff\"}", fn (): string => str_repeat('[', 1_000).str_repeat(']', 1_000)]);

it('reads a line of 256 KB, and no more', function (): void {
    $length = strlen(json_encode([...$this->record, 'path' => '']));

    expect(($this->decode)(['path' => str_repeat('a', 262_144 - $length)]))->not->toBeNull()
        ->and(fn () => ($this->decode)(['path' => str_repeat('a', 262_145 - $length)]))
        ->toThrow(UnreadableRecordException::class, 'over 256 KB');
});

it('skips events of more than 90 days before the sealing', function (int|float|string $timestamp): void {
    expect(($this->decode)(['timestamp' => $timestamp]))->toBeNull();
})->with([
    'by a microsecond' => fn (): int => 1_798_539_305_000_000 - 90 * 86_400_000_000 - 1,
    '1970' => 0,
    'before 1970' => -500_000,
    'far below any column' => -1e30,
    'as text' => '5',
]);

it('refuses events of more than a day after the sealing', function (int|float|string $timestamp): void {
    expect(fn () => ($this->decode)(['timestamp' => $timestamp]))
        ->toThrow(UnreadableRecordException::class, 'more than a day ahead');
})->with([
    'by a microsecond' => fn (): int => 1_798_539_305_000_000 + 86_400_000_000 + 1,
    '2149' => 5_662_310_399_999_999,
    'far above any column' => 1e30,
    'as text' => '5662310399999999',
]);

it('keeps events of exactly 90 days before and a day after the sealing', function (int $offset): void {
    expect(($this->decode)(['timestamp' => $this->sealedAt + $offset])->timestamp)->toBe($this->sealedAt + $offset);
})->with([-90 * 86_400_000_000, 86_400_000_000, 0]);

it('sets a record of an unknown version aside even when it is old', function (): void {
    ($this->decode)(['v' => 2, 'timestamp' => 0]);
})->throws(UnreadableRecordException::class, 'unknown version or type');

it('judges the time as it was sent, not as its column limits it', function (): void {
    // Limited to its column, this time would be exactly the time of the sealing.
    $this->sealedAt = 0;

    expect(($this->decode)(['timestamp' => -90 * 86_400_000_000 - 1]))->toBeNull();
});
