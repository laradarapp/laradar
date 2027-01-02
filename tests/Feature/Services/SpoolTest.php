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
    $this->spool = $this->spool();
    $this->environmentUuid = (string) Str::uuid();
    $this->batchId = (string) Str::uuid7();

    $this->accept = function (): string {
        $this->spool->accept($this->environmentUuid, (string) Str::uuid7(), hash('sha256', 'a'), streamOf('a'));

        return array_last($this->spool->waiting());
    };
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

    foreach (['', 'tmp', 'incoming', 'sealing', 'sealed', 'replaying', 'quarantine', 'quarantine/records'] as $directory) {
        expect(fileperms($this->spoolPath($directory)) & 0777)->toBe(0770, $directory);
    }
});

it('keeps the group of its directory for all that it creates in it', function (): void {
    mkdir($this->spoolPath());
    chmod($this->spoolPath(), 02770);

    $this->spool->accept($this->environmentUuid, $this->batchId, hash('sha256', ''), streamOf(''));

    // The last one lies two levels below, so each level has to hand the bit on.
    foreach (['incoming', 'quarantine', 'quarantine/records'] as $directory) {
        expect(fileperms($this->spoolPath($directory)) & 07777)->toBe(02770, $directory);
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
        expect($operation === 'accept' ? $accept : fn () => $this->spool->seal($this->spool->waiting()))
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

it('lists one waiting batch of each environment by the time in its id when they arrived together', function (): void {
    $first = '01a2c14b-0000-7000-8000-000000000000';
    $second = '01a2c14b-0001-7000-8000-000000000000';
    $third = '01a2c14b-0002-7000-8000-000000000000';

    foreach ([['f', $first], ['0', $third], ['a', $second]] as [$digit, $batchId]) {
        $this->spool->accept(str_repeat($digit, 8).'-0000-4000-8000-000000000000', $batchId, hash('sha256', 'a'), streamOf('a'));
    }

    array_map(fn (string $name): bool => touch($this->spoolPath("incoming/{$name}"), 1_000), $this->spoolFiles('incoming'));

    expect(array_map(fn (string $file): string => $this->spool->identify($file)[1], $this->spool->waiting()))
        ->toBe([$first, $second, $third]);
});

it('lists waiting batches in turns, starting with the environment whose next one arrived first', function (): void {
    $this->spool->waiting(); // Creates the directories.

    // The time at which each arrived. The ids of "busy" all claim to be older than any other.
    foreach ([
        'busy' => ['0000' => 30, '0001' => 10, '0002' => 31, '0003' => 32, '0004' => 33],
        'calm' => ['7001' => 20, '7002' => 21],
        'last' => ['6000' => 40],
    ] as $name => $batches) {
        $environmentUuids[$name] = (string) Str::uuid();

        foreach ($batches as $digits => $arrivedAt) {
            touch($this->spoolPath("incoming/{$environmentUuids[$name]}_00000000-{$digits}-7000-8000-000000000000.gz"), $arrivedAt);
        }
    }

    $order = fn (): array => array_map(function (string $file) use ($environmentUuids): string {
        [$environmentUuid, $batchId] = $this->spool->identify($file);

        return array_search($environmentUuid, $environmentUuids, true).' '.substr($batchId, 9, 4);
    }, $this->spool->waiting());
    $expected = ['calm 7001', 'busy 0000', 'last 6000', 'calm 7002', 'busy 0001', 'busy 0002', 'busy 0003', 'busy 0004'];

    expect($order())->toBe($expected);

    // As a drainer leaves it that is killed while it claims them.
    foreach (array_slice($this->spool->waiting(), 0, 3) as $file) {
        rename($file, $this->spoolPath('sealing/'.basename($file)));
    }

    $this->spool->recover();

    expect($order())->toBe($expected);
});

it('reads the environment and batch from a name, and refuses any other name', function (): void {
    $name = "{$this->environmentUuid}_{$this->batchId}";

    foreach (['.gz', '.replay', '.set-aside'] as $suffix) {
        expect($this->spool->identify("/spool/{$name}{$suffix}"))->toBe([$this->environmentUuid, $this->batchId]);
    }

    expect(fn () => $this->spool->identify('/spool/other_name.gz'))->toThrow(RuntimeException::class, 'other_name.gz');
});

it('seals only the batches it is given, and can seal again', function (): void {
    $first = ($this->accept)();
    $second = ($this->accept)();

    $sealed = $this->spool->seal([$first]);

    expect(Str::isUuid(basename($sealed), 7))->toBeTrue()
        ->and(array_map(basename(...), $this->spool->sources($sealed)))->toBe([basename($first)])
        ->and($this->spool->waiting())->toBe([$second])
        ->and($this->spool->nextSealed())->toBe($sealed);

    $this->spool->seal([$second]);

    expect($this->spoolFiles('sealed'))->toHaveCount(2)
        ->and($this->spool->nextSealed())->toBe($sealed);
});

it('does not seal over what is left in sealing', function (): void {
    $left = ($this->accept)();
    rename($left, $this->spoolPath('sealing/'.basename($left)));
    $new = ($this->accept)();

    expect(fn () => $this->spool->seal([$new]))->toThrow(RuntimeException::class, 'is not empty')
        ->and($this->spool->waiting())->toBe([$new]);
});

it('deletes the waiting batches it is told to', function (): void {
    $resent = ($this->accept)();
    $new = ($this->accept)();

    $this->spool->discard([$resent]);

    expect($this->spool->waiting())->toBe([$new]);
});

it('returns what an interrupted run had claimed', function (): void {
    $claimed = ($this->accept)();
    rename($claimed, $this->spoolPath('sealing/'.basename($claimed)));
    $sealed = $this->spoolPath('sealed/'.Str::uuid7());
    mkdir($sealed);
    mkdir($this->spoolPath('replaying/'.$this->batchId));
    touch($this->spoolPath("replaying/{$this->batchId}/a_b.replay"));
    touch($this->spoolPath('replaying/request'));

    $this->spool->recover();

    expect($this->spool->waiting())->toBe([$claimed])
        ->and($this->spoolFiles('sealing'))->toBe([])
        ->and($this->spoolFiles('quarantine/records'))->toBe(['a_b.set-aside'])
        ->and($this->spoolFiles('replaying'))->toBe(['request'])
        ->and($this->spool->nextSealed())->toBe($sealed);
});

it('replays only what a drainer put into quarantine', function (): void {
    $sealed = $this->spool->seal([($this->accept)()]);
    $this->spool->quarantine($sealed);
    mkdir($this->spoolPath('quarantine/looked-at'));
    touch($this->spoolPath('quarantine/notes.txt'));
    touch($this->spoolPath('quarantine/records/notes.txt'));
    $this->spool->requestReplay();

    $this->spool->replayQuarantined();

    expect($this->spoolFiles('sealed'))->toBe([basename($sealed)])
        ->and($this->spoolFiles('quarantine'))->toBe(['looked-at', 'notes.txt'])
        ->and($this->spoolFiles('quarantine/records'))->toBe(['notes.txt'])
        ->and($this->spool->isReplayRequested())->toBeFalse()
        ->and($this->spoolFiles('replaying'))->toBe([]);
});

it('says which directories of a replay have a new id', function (): void {
    $sealed = $this->spool->seal([($this->accept)()]);
    $this->spool->quarantine($sealed);
    array_map(fn (): array => $this->setAsideRecords([[1, 'x']]), range(1, 6));
    $this->spool->requestReplay();

    $new = $this->spool->replayQuarantined();

    expect($new)->toHaveCount(2)
        ->and([$sealed, ...$new])->toEqualCanonicalizing($this->spool->files($this->spoolPath('sealed')));
});

it('allows one drainer per spool', function (): void {
    $lock = $this->spool->lock();

    expect($lock)->toBeResource()
        ->and($this->spool()->lock())->toBeNull();

    fclose($lock);

    expect($this->spool->lock())->toBeResource();
});

it('marks a table as stored', function (): void {
    $sealed = $this->spool->seal([($this->accept)()]);

    expect($this->spool->isStored($sealed, 'request_events'))->toBeFalse();

    $this->spool->markStored($sealed, 'request_events');

    expect($this->spool->isStored($sealed, 'request_events'))->toBeTrue()
        ->and($this->spool->isStored($sealed, 'ingest_receipts'))->toBeFalse()
        ->and($this->spool->sources($sealed))->toHaveCount(1);
});

it('finishes a sealed directory in an order that a kill cannot harm', function (): void {
    $this->spool->accept($this->environmentUuid, $this->batchId, hash('sha256', 'a'), streamOf('a'));
    $sealed = $this->spool->seal($this->spool->waiting());
    $source = "{$this->environmentUuid}_{$this->batchId}";
    file_put_contents("{$sealed}/{$source}.set-aside", 'set aside');
    file_put_contents("{$sealed}/.unfinished.tmp", '');
    $this->spool->markStored($sealed, 'request_events');
    $this->spool->markStored($sealed, 'ingest_receipts');

    $left = [];
    $contents = fn (): array => is_dir($sealed) ? array_values(array_diff(scandir($sealed), ['.', '..'])) : ['gone'];
    $spool = $this->spool(afterChange: function () use (&$left, $contents): void {
        $left[] = $contents();
    });

    $spool->finish($sealed);

    expect($left)->toBe([
        ['.unfinished.tmp', "{$source}.gz", 'ingest_receipts.stored', 'request_events.stored'],
        ['.unfinished.tmp', 'ingest_receipts.stored', 'request_events.stored'],
        ['ingest_receipts.stored', 'request_events.stored'],
        ['ingest_receipts.stored'],
        [],
        ['gone'],
    ])->and(file_get_contents($this->spoolPath("quarantine/records/{$source}.set-aside")))->toBe('set aside');
});

it('reports a finished write and the rename that follows it separately', function (): void {
    $sealed = $this->spool->seal([($this->accept)()]);
    $seen = [];
    $spool = $this->spool(afterChange: function () use (&$seen, $sealed): void {
        $seen[] = [is_file("{$sealed}/.request_events.stored.tmp"), is_file("{$sealed}/request_events.stored")];
    });

    $spool->markStored($sealed, 'request_events');

    expect($seen)->toBe([[true, false], [false, true]]);
});

it('writes a decision complete or not at all', function (): void {
    $sealed = $this->spool->seal([($this->accept)()]);
    [$source] = $this->spool->sources($sealed);
    $entry = ['line' => 1, 'reason' => 'A reason.', 'data' => 'a'];

    $this->spool->decide($source, []);

    expect($this->spool->decision($source))->toBeNull()
        ->and($this->spoolFiles('sealed/*'))->toHaveCount(1);

    $interrupted = (function () use ($entry): Generator {
        yield $entry;
        yield $entry;
        throw new LogicException;
    })();

    expect(fn () => $this->spool->decide($source, $interrupted))->toThrow(LogicException::class)
        ->and($this->spool->decision($source))->toBeNull();

    $this->spool->decide($source, [$entry]);

    expect(basename($this->spool->decision($source)))->toBe(basename($source, '.gz').'.set-aside')
        ->and(file($this->spool->decision($source)))->toHaveCount(1);
});
