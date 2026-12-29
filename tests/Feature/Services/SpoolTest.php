<?php

declare(strict_types=1);

use App\Services\Spool\HashMismatchException;
use App\Services\Spool\Spool;
use Illuminate\Support\Str;

function streamOf(string $content): mixed
{
    $stream = fopen('php://memory', 'w+b');
    fwrite($stream, $content);
    rewind($stream);

    return $stream;
}

beforeEach(function (): void {
    $this->spool = new Spool($this->spoolPath());
    $this->environmentUuid = (string) Str::uuid();
    $this->batchId = (string) Str::uuid7();
});

it('stores a body larger than one read, byte for byte', function (): void {
    $content = random_bytes(300_000);

    $this->spool->accept($this->environmentUuid, $this->batchId, hash('sha256', $content), streamOf($content));

    expect(file_get_contents($this->spoolPath("incoming/{$this->environmentUuid}_{$this->batchId}.gz")))->toBe($content)
        ->and($this->spoolFiles('tmp'))->toBe([]);
});

it('creates its directories with an explicit mode', function (): void {
    $previous = umask(077);

    try {
        $this->spool->accept($this->environmentUuid, $this->batchId, hash('sha256', ''), streamOf(''));
    } finally {
        umask($previous);
    }

    foreach (['', 'tmp', 'incoming', 'sealing', 'sealed'] as $directory) {
        expect(fileperms($this->spoolPath($directory)) & 0777)->toBe(0770, $directory);
    }
});

it('keeps nothing when the hash does not match', function (): void {
    expect(fn () => $this->spool->accept($this->environmentUuid, $this->batchId, hash('sha256', 'a'), streamOf('b')))
        ->toThrow(HashMismatchException::class)
        ->and($this->spoolFiles('tmp'))->toBe([])
        ->and($this->spoolFiles('incoming'))->toBe([]);
});

it('keeps nothing in tmp when the batch cannot be moved', function (): void {
    // A directory in the way makes the rename fail.
    mkdir($this->spoolPath("incoming/{$this->environmentUuid}_{$this->batchId}.gz"), recursive: true);

    expect(fn () => $this->spool->accept($this->environmentUuid, $this->batchId, hash('sha256', 'a'), streamOf('a')))
        ->toThrow(Exception::class)
        ->and($this->spoolFiles('tmp'))->toBe([]);
});
