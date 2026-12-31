<?php

declare(strict_types=1);

use App\DTOs\Events\RequestEventDto;
use App\DTOs\Events\UnreadableRecordException;

const ENVIRONMENT_UUID = '0b8f7a52-6f0e-4c39-9d52-2f1f0a8f4c11';

beforeEach(function (): void {
    $this->record = [
        'v' => 1,
        'type' => 'request',
        'timestamp' => 1_790_000_000_000_042,
        'trace_id' => 'trace',
        'execution_id' => 'execution',
        'duration' => 1_234,
        'method' => 'GET',
        'domain' => '',
        'path' => '/products/{product}',
        'status' => 200,
    ];

    $this->row = fn (array $changes = []): array => RequestEventDto::fromRecord(ENVIRONMENT_UUID, [...$this->record, ...$changes], '')->toRow();
});

it('turns a record into a row', function (): void {
    expect(($this->row)())->toBe([
        'environment_uuid' => ENVIRONMENT_UUID,
        'group_hash' => hash('xxh128', "GET\0\0/products/{product}"),
        'timestamp' => '2026-09-21 14:13:20.000042',
        'trace_id' => 'trace',
        'execution_id' => 'execution',
        'user' => '',
        'duration' => 1_234,
        'method' => 'GET',
        'domain' => '',
        'path' => '/products/{product}',
        'status' => 200,
        'server' => '',
    ]);
});

it('reads the signed-in user, and takes a request without one for that of a guest', function (array $changes, string $user): void {
    expect(($this->row)($changes)['user'])->toBe($user);
})->with([
    'absent' => [[], ''],
    'null' => [['user' => null], ''],
    'empty' => [['user' => ''], ''],
    'text' => [['user' => '1207'], '1207'],
    'number' => [['user' => 1207], '1207'],
]);

it('takes a user that is neither text nor a number for a guest', function (mixed $user): void {
    expect(($this->row)(['user' => $user]))->toBe(($this->row)());
})->with([[['id' => 'marker']], [[]], true, false]);

it('reads the server, and never refuses a record for it', function (mixed $server, string $expected): void {
    expect(($this->row)(['server' => $server]))->toBe([...($this->row)(), 'server' => $expected]);
})->with([['web-1', 'web-1'], [5, '5'], [null, ''], [true, ''], [['marker'], '']]);

it('groups by method, domain and route', function (): void {
    $hash = ($this->row)()['group_hash'];

    expect(($this->row)(['status' => 500, 'duration' => 9])['group_hash'])->toBe($hash)
        ->and(($this->row)(['method' => 'POST'])['group_hash'])->not->toBe($hash)
        ->and(($this->row)(['domain' => 'api.example.com'])['group_hash'])->not->toBe($hash)
        ->and(($this->row)(['path' => '/products'])['group_hash'])->not->toBe($hash);
});

it('ignores unknown fields and never takes the environment from the record', function (): void {
    $row = ($this->row)(['environment' => 'other', 'environment_uuid' => 'other', 'new_field' => ['a' => 1]]);

    expect($row)->toBe(($this->row)());
});

it('fits numbers to their column', function (string $field, int|float|string $value, int|string $expected): void {
    expect(($this->row)([$field => $value])[$field])->toBe($expected);
})->with([
    ['status', 70_000, 65_535],
    ['status', 65_535, 65_535],
    ['status', -1, 0],
    ['status', 1e30, 65_535],
    ['status', 200.0, 200],
    ['duration', -1, 0],
    ['duration', PHP_INT_MAX, PHP_INT_MAX],
    ['duration', 1e30, PHP_INT_MAX],
    ['duration', -1e30, 0],
    ['status', '200', 200],
    ['status', 200.7, 200],
    ['status', '200.7', 200],
    ['status', '1e30', 65_535],
    ['duration', -0.5, 0],
    ['duration', '9223372036854775808', PHP_INT_MAX],
    ['timestamp', '1790000000000042', '2026-09-21 14:13:20.000042'],
    ['timestamp', -500_000, '1970-01-01 00:00:00.000000'],
    ['timestamp', PHP_INT_MIN, '1970-01-01 00:00:00.000000'],
    ['timestamp', 0, '1970-01-01 00:00:00.000000'],
    ['timestamp', 5_662_310_399_999_999, '2149-06-06 23:59:59.999999'],
    ['timestamp', 5_662_310_400_000_000, '2149-06-06 23:59:59.999999'],
    ['timestamp', PHP_INT_MAX, '2149-06-06 23:59:59.999999'],
    ['timestamp', 1e30, '2149-06-06 23:59:59.999999'],
]);

it('stores numbers as text where the column holds text', function (int|float $value, string $expected): void {
    expect(($this->row)(['path' => $value])['path'])->toBe($expected);
})->with([[5, '5'], [5.5, '5.5'], [-1, '-1']]);

it('refuses a record of an unknown version or type', function (array $changes): void {
    expect(fn () => ($this->row)($changes))
        ->toThrow(UnreadableRecordException::class, 'The record has an unknown version or type.');
})->with([[['v' => 2]], [['v' => null]], [['type' => 'marker']], [['type' => null]]]);

it('refuses a value that does not fit its column, and names the field but not the value', function (string $field, mixed $value): void {
    expect(fn () => ($this->row)([$field => $value]))->toThrow(function (UnreadableRecordException $exception) use ($field): void {
        expect($exception->getMessage())->toContain($field)->not->toContain('marker');
    });
})->with(['timestamp', 'duration', 'status', 'trace_id', 'execution_id', 'method', 'domain', 'path'])
    ->with([true, false, null, [[]], [['marker' => 'marker']]]);

it('refuses text that is not a number where the column holds a number', function (string $field, string $value): void {
    expect(fn () => ($this->row)([$field => $value]))->toThrow(function (UnreadableRecordException $exception) use ($field): void {
        expect($exception->getMessage())->toContain($field)->not->toContain('marker');
    });
})->with(['timestamp', 'duration', 'status'])->with(['marker', '', '200 marker', '0x1F']);

it('refuses a record with a missing field', function (string $field): void {
    unset($this->record[$field]);

    expect(fn () => ($this->row)())->toThrow(UnreadableRecordException::class);
})->with(['v', 'type', 'timestamp', 'duration', 'status', 'trace_id', 'execution_id', 'method', 'domain', 'path']);
