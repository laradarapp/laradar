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
    $this->spool = new Spool($this->spoolPath(), minimumFreeBytes: 0);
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

it('refuses to store anything when the free space cannot be read', function (): void {
    // disk_free_space() does not support stream wrappers. This one makes every path look like a directory.
    $wrapper = new class
    {
        /** @var resource|null */
        public $context;

        /**
         * @return array<string, int>
         */
        public function url_stat(): array
        {
            return ['mode' => 0040770];
        }
    };
    stream_wrapper_register('nospace', $wrapper::class);

    try {
        (new Spool('nospace://spool', minimumFreeBytes: 0))
            ->accept($this->environmentUuid, $this->batchId, hash('sha256', 'a'), streamOf('a'));
    } finally {
        stream_wrapper_unregister('nospace');
    }
})->throws(RuntimeException::class, 'Could not read the free space of nospace://spool.');

it('says what it could not do when a directory cannot be used', function (string $directory, string $message): void {
    $accept = fn () => $this->spool->accept($this->environmentUuid, (string) Str::uuid7(), hash('sha256', 'a'), streamOf('a'));
    $accept();
    chmod($this->spoolPath($directory), 0000);

    try {
        expect($accept)->toThrow(function (RuntimeException $exception) use ($message): void {
            expect($exception::class)->toBe(RuntimeException::class)
                ->and($exception->getMessage())->toStartWith($message.$this->spoolPath());
        });
    } finally {
        chmod($this->spoolPath($directory), 0770);
    }
})->with([
    ['tmp', 'Could not create '],
    ['incoming', 'Could not move '],
]);

it('syncs the directories that another process created', function (string $operation): void {
    $accept = fn () => $this->spool->accept($this->environmentUuid, (string) Str::uuid7(), hash('sha256', 'a'), streamOf('a'));
    $accept();
    [$waiting] = $this->spoolFiles('incoming');

    // Syncing a directory opens it for reading. Nothing else here needs to read the root.
    chmod($this->spoolPath(), 0300);

    try {
        expect($operation === 'accept' ? $accept : fn () => $this->spool->seal())
            ->toThrow(RuntimeException::class, "Could not sync {$this->spoolPath()}.");
    } finally {
        chmod($this->spoolPath(), 0770);
    }

    expect($this->spoolFiles('incoming'))->toBe([$waiting])
        ->and($this->spoolFiles('sealing'))->toBe([])
        ->and($this->spoolFiles('tmp'))->toBe([]);
})->with(['accept', 'seal']);

it('keeps nothing in tmp when the batch cannot be moved', function (): void {
    // A directory in the way makes the rename fail.
    mkdir($this->spoolPath("incoming/{$this->environmentUuid}_{$this->batchId}.gz"), recursive: true);

    expect(fn () => $this->spool->accept($this->environmentUuid, $this->batchId, hash('sha256', 'a'), streamOf('a')))
        ->toThrow(Exception::class)
        ->and($this->spoolFiles('tmp'))->toBe([]);
});
