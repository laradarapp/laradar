<?php

declare(strict_types=1);

use App\DTOs\Events\RequestEventDto;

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

    $this->row = fn (array $changes = []): array => RequestEventDto::fromRecord(ENVIRONMENT_UUID, [...$this->record, ...$changes])->toRow();
});

it('turns a record into a row', function (): void {
    expect(($this->row)())->toBe([
        'environment_uuid' => ENVIRONMENT_UUID,
        'group_hash' => hash('xxh128', "GET\0\0/products/{product}"),
        'timestamp' => '2026-09-21 14:13:20.000042',
        'trace_id' => 'trace',
        'execution_id' => 'execution',
        'duration' => 1_234,
        'method' => 'GET',
        'domain' => '',
        'path' => '/products/{product}',
        'status' => 200,
    ]);
});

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

it('limits integers to the range of their column', function (string $field, int|float $value, int|string $expected): void {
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
    ['timestamp', -500_000, '1970-01-01 00:00:00.000000'],
    ['timestamp', PHP_INT_MIN, '1970-01-01 00:00:00.000000'],
    ['timestamp', 0, '1970-01-01 00:00:00.000000'],
    ['timestamp', 5_662_310_399_999_999, '2149-06-06 23:59:59.999999'],
    ['timestamp', 5_662_310_400_000_000, '2149-06-06 23:59:59.999999'],
    ['timestamp', PHP_INT_MAX, '2149-06-06 23:59:59.999999'],
    ['timestamp', 1e30, '2149-06-06 23:59:59.999999'],
]);

it('refuses a record it cannot read, without quoting it', function (array $changes): void {
    expect(fn () => ($this->row)($changes))->toThrow(function (RuntimeException $exception): void {
        expect($exception->getMessage())->not->toContain('marker');
    });
})->with([
    'unknown version' => [['v' => 2]],
    'unknown type' => [['type' => 'marker']],
    'missing field' => [['path' => null]],
    'wrong type' => [['status' => 'marker']],
    'fraction' => [['status' => 200.5]],
]);
