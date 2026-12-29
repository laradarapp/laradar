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

it('refuses a record it cannot read, without quoting it', function (array $changes): void {
    expect(fn () => ($this->row)($changes))->toThrow(function (RuntimeException $exception): void {
        expect($exception->getMessage())->not->toContain('marker');
    });
})->with([
    'unknown version' => [['v' => 2]],
    'unknown type' => [['type' => 'marker']],
    'missing field' => [['path' => null]],
    'wrong type' => [['status' => 'marker']],
]);
