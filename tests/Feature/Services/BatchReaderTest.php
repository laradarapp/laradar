<?php

declare(strict_types=1);

use App\Services\Spool\BatchReader;

beforeEach(function (): void {
    mkdir($this->spoolPath());

    $this->read = function (string $content): array {
        file_put_contents($this->spoolPath('batch.gz'), $content);

        return iterator_to_array((new BatchReader)->records($this->spoolPath('batch.gz')));
    };
});

it('reads every record of the golden batch', function (): void {
    $lines = explode("\n", trim(formatFixture('batch.ndjson')));

    expect(($this->read)(formatFixture('batch.ndjson.gz')))
        ->toHaveCount(4)
        ->toBe(array_combine(range(1, 4), array_map(fn (string $line) => json_decode($line, true), $lines)));
});

it('skips empty lines and accepts a missing final newline', function (): void {
    expect(($this->read)(gzencode("\n{\"a\":1}\n\n\n{\"a\":2}")))->toBe([2 => ['a' => 1], 5 => ['a' => 2]]);
});

it('reads lines longer than one read', function (): void {
    $records = array_map(fn (): array => ['a' => bin2hex(random_bytes(50_000))], range(1, 5));

    expect(array_values(($this->read)(gzencode(implode("\n", array_map(json_encode(...), $records))))))->toBe($records);
});

it('refuses a damaged batch without quoting it', function (string $content): void {
    expect(fn () => ($this->read)($content))->toThrow(function (RuntimeException $exception): void {
        expect($exception->getMessage())->toContain('batch.gz')->not->toContain('marker');
    });
})->with([
    'ends early' => fn (): string => substr(formatFixture('batch.ndjson.gz'), 0, -20),
    'ends before the checksum' => fn (): string => substr(formatFixture('batch.ndjson.gz'), 0, -8),
    'wrong checksum' => fn (): string => substr_replace(formatFixture('batch.ndjson.gz'), 'XXXX', -8, 4),
    'bytes after the end' => fn (): string => formatFixture('batch.ndjson.gz').'more',
    'not gzip' => 'marker',
    'empty file' => '',
    'invalid JSON' => fn (): string => gzencode('{"a":"marker"'),
    'not an object' => fn (): string => gzencode('"marker"'),
]);
