<?php

declare(strict_types=1);

use App\DTOs\Ingest\SpoolStatusDto;
use App\Services\Spool\Spool;
use App\Services\Spool\SpoolStatus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->freezeSecond();

    $this->put = function (string $path, int $age = 0, string $content = 'four'): string {
        File::ensureDirectoryExists(dirname($this->spoolPath($path)));
        file_put_contents($this->spoolPath($path), $content);
        touch($this->spoolPath($path), (int) now()->timestamp - $age);

        return $this->spoolPath($path);
    };

    $this->source = fn (): string => Str::uuid().'_'.Str::uuid7();
    $this->read = fn (?int $limit = null): SpoolStatusDto => app(SpoolStatus::class)->read($limit);
});

it('finds nothing in a spool that does not exist yet', function (): void {
    expect(($this->read)())->toEqual(new SpoolStatusDto(0, 0, null, 0, freeBytes: $this->freeBytes))
        ->and(($this->read)()->oldestAge)->toBeNull()
        ->and($this->spoolPath())->not->toBeDirectory();
});

it('counts a batch wherever it waits', function (string $directory, string $suffix): void {
    ($this->put)("{$directory}/".($this->source)().$suffix, age: 750);

    expect(($this->read)())->toEqual(new SpoolStatusDto(1, 4, 750, 0, freeBytes: $this->freeBytes))
        ->and(($this->read)()->oldestAge)->toBe('12 minutes');
})->with([
    'accepted' => ['incoming', '.gz'],
    'being claimed' => ['sealing', '.gz'],
    'sealed' => ['sealed/01980000-0000-7000-8000-000000000000', '.gz'],
    'being replayed' => ['sealed/01980000-0000-7000-8000-000000000000', '.replay'],
]);

it('adds up all waiting batches and takes the age of the oldest', function (): void {
    ($this->put)('incoming/'.($this->source)().'.gz', age: 5);
    ($this->put)('sealing/'.($this->source)().'.gz', age: 90);
    ($this->put)('sealed/'.Str::uuid7().'/'.($this->source)().'.gz', age: 10, content: 'sixsix');
    ($this->put)('sealed/'.Str::uuid7().'/'.($this->source)().'.gz', age: 20);

    expect(($this->read)())->toEqual(new SpoolStatusDto(4, 18, 90, 0, freeBytes: $this->freeBytes));
});

it('says whether the drainer waits for free space', function (int|false $free, ?bool $isFull): void {
    File::ensureDirectoryExists($this->spoolPath());
    $this->freeBytes = $free;

    expect(($this->read)())->isFull->toBe($isFull)->freeBytes->toBe($free === false ? null : $free);
})->with([
    'enough' => [Spool::RESERVE_BYTES, false],
    'a byte too few' => [Spool::RESERVE_BYTES - 1, true],
    'unknown' => [false, null],
]);

it('counts what is in quarantine, but not as waiting', function (): void {
    $drainBatch = Str::uuid7();
    ($this->put)("quarantine/{$drainBatch}/".($this->source)().'.gz', age: 900);
    ($this->put)("quarantine/{$drainBatch}/".($this->source)().'.gz', age: 900);
    ($this->put)('quarantine/records/'.($this->source)().'.set-aside', age: 900);
    ($this->put)('quarantine/records/'.($this->source)().'.set-aside', age: 900);

    expect(($this->read)())->toEqual(new SpoolStatusDto(0, 0, null, 3, freeBytes: $this->freeBytes));
});

it('ignores files that are not batches', function (): void {
    $source = ($this->source)();
    $drainBatch = Str::uuid7();

    foreach ([
        'drainer.lock', 'tmp/'.Str::uuid7(), 'replaying/request', "incoming/.{$source}.gz",
        "sealed/{$drainBatch}/{$source}.set-aside", "sealed/{$drainBatch}/request_events.stored",
        "sealed/{$drainBatch}/.ingest_receipts.stored.tmp", "quarantine/records/.{$source}.set-aside.tmp",
    ] as $path) {
        ($this->put)($path, age: 900);
    }

    expect(($this->read)())->toEqual(new SpoolStatusDto(0, 0, null, 0, freeBytes: $this->freeBytes));
});

it('stops counting at the limit', function (): void {
    foreach (range(1, 4) as $_) {
        ($this->put)('incoming/'.($this->source)().'.gz');
        ($this->put)('quarantine/records/'.($this->source)().'.set-aside');
    }

    expect(($this->read)(3))->toEqual(new SpoolStatusDto(3, 12, 0, 3, freeBytes: $this->freeBytes))
        ->and(($this->read)())->toEqual(new SpoolStatusDto(4, 16, 0, 4, freeBytes: $this->freeBytes));
});

it('does not count a file that vanishes while it reads', function (): void {
    File::ensureDirectoryExists($this->spoolPath('incoming'));
    symlink($this->spoolPath('gone'), $this->spoolPath('incoming/'.($this->source)().'.gz'));

    expect(($this->read)())->toEqual(new SpoolStatusDto(0, 0, null, 0, freeBytes: $this->freeBytes));
});

it('fails when a directory cannot be read', function (string $directory): void {
    File::ensureDirectoryExists($this->spoolPath('incoming'));
    File::ensureDirectoryExists($this->spoolPath('quarantine/records'));
    $path = $this->spoolPath($directory);
    chmod($path, 0);

    try {
        expect(fn () => ($this->read)())->toThrow(RuntimeException::class, "Could not read {$path}.");
    } finally {
        chmod($path, 0770);
    }
})->with(['incoming', 'quarantine/records', '']);

it('fails when a directory above the spool cannot be entered', function (string $spool): void {
    $parent = $this->spoolPath('parent');
    File::ensureDirectoryExists("{$parent}/spool");
    config(['laradar.spool.path' => "{$parent}/{$spool}"]);
    chmod($parent, 0600);

    try {
        expect(fn () => ($this->read)())->toThrow(RuntimeException::class, "Could not read {$parent}/{$spool}.");
    } finally {
        chmod($parent, 0770);
    }

    expect(($this->read)())->toEqual(new SpoolStatusDto(0, 0, null, 0, freeBytes: $this->freeBytes));
})->with(['spool', 'missing/spool']);
