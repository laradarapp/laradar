<?php

declare(strict_types=1);

use App\Actions\Alerts\CheckInstallAction;
use App\DTOs\Alerts\InstallStateDto;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\InsufficientSpaceException;
use App\Services\Spool\Spool;
use App\Services\Spool\SpoolStatus;
use Illuminate\Support\Facades\File;

/**
 * @return array<string, array{int, int, int|false, string}> the change time, mode and size of everything in the spool, and its content
 */
function spoolContent(): array
{
    clearstatcache();
    $content = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(test()->spoolPath()), RecursiveIteratorIterator::SELF_FIRST) as $path => $file) {
        if ($file->getFilename() !== '..') {
            $content[$path] = [$file->getMTime(), $file->getPerms(), $file->getSize(), $file->isFile() ? md5_file($path) : ''];
        }
    }

    return $content;
}

it('finds nothing wrong with an install that is well, also before its spool exists', function (): void {
    $state = app(CheckInstallAction::class)();

    expect($state)->facts->toBe([])->unknown->toBe([])
        ->and($state->storesEvents())->toBeTrue()
        ->and($state->canBeRead())->toBeTrue()
        ->and($this->spoolPath())->not->toBeDirectory();
});

it('finds a backlog and a quarantine, and changes nothing in the spool', function (): void {
    $this->acceptBatch(gzencode(requestRecord()));
    $this->setAsideRecords([[1, 'x']]);
    touch(glob($this->spoolPath('incoming/*'))[0], now()->getTimestamp() - 301);
    $before = spoolContent();

    $state = app(CheckInstallAction::class)();

    expect($state->facts)->toBe([InstallStateDto::BACKLOG => ['count' => 1, 'age' => '5 minutes'], InstallStateDto::QUARANTINE => ['count' => 1]])
        ->and($state->storesEvents())->toBeFalse()
        ->and(spoolContent())->toBe($before);

    touch(glob($this->spoolPath('incoming/*'))[0], now()->getTimestamp() - 200);
    $state = app(CheckInstallAction::class)();

    // What is in quarantine keeps no other event from being stored.
    expect(array_keys($state->facts))->toBe([InstallStateDto::QUARANTINE])->and($state->storesEvents())->toBeTrue();
});

it('agrees with ingest about when batches are refused', function (int $floor, int $free, bool $isRefused): void {
    config(['laradar.spool.min_free_bytes' => $floor]);
    app()->forgetInstance(Spool::class);
    $this->freeBytes = $free;

    $state = app(CheckInstallAction::class)();

    expect(isset($state->facts[InstallStateDto::REFUSING]))->toBe($isRefused)
        ->and($state->storesEvents())->toBe(! $isRefused);

    $accept = fn () => $this->acceptBatch(gzencode(requestRecord()));
    $isRefused ? expect($accept)->toThrow(InsufficientSpaceException::class) : $accept();
})->with([
    'at the floor' => [5_000_000_000, 5_000_000_000, false],
    'one byte below it' => [5_000_000_000, 4_999_999_999, true],
    'at the least floor, with a lower one set' => [1_000, Spool::LEAST_FLOOR_BYTES, false],
    'one byte below that' => [1_000, Spool::LEAST_FLOOR_BYTES - 1, true],
]);

it('tells a disk on which the drainer waits from one on which only ingest refuses', function (int $free, array $facts): void {
    File::ensureDirectoryExists($this->spoolPath());
    $this->freeBytes = $free;

    expect(array_keys(app(CheckInstallAction::class)()->facts))->toBe($facts);
})->with([
    [Spool::RESERVE_BYTES, [InstallStateDto::REFUSING]],
    [Spool::RESERVE_BYTES - 1, [InstallStateDto::DISK, InstallStateDto::REFUSING]],
]);

it('does not take what it cannot find out for fine', function (): void {
    File::ensureDirectoryExists($this->spoolPath());
    $this->freeBytes = false;
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    $state = app(CheckInstallAction::class)();

    expect($state)->facts->toBe([])->unknown->toBe([InstallStateDto::DISK, InstallStateDto::REFUSING, InstallStateDto::TABLES])
        ->and($state->storesEvents())->toBeFalse()
        ->and($state->canBeRead())->toBeFalse();
});

it('says that the spool cannot be read', function (): void {
    File::ensureDirectoryExists($this->spoolPath('incoming'));
    chmod($this->spoolPath(), 0);

    try {
        $state = app(CheckInstallAction::class)();
    } finally {
        chmod($this->spoolPath(), 0755);
    }

    expect($state->unknown)->toBe([InstallStateDto::BACKLOG, InstallStateDto::QUARANTINE, InstallStateDto::DISK, InstallStateDto::REFUSING]);
});

it('finds tables and views that ClickHouse lacks', function (string $missing): void {
    $this->app->instance(ClickHouse::class, $this->incompleteClickHouse($missing));

    $state = app(CheckInstallAction::class)();

    expect($state->facts[InstallStateDto::TABLES]['count'])->toBe(1)
        ->and($state->facts[InstallStateDto::TABLES]['names'])->toBe([$missing])
        ->and($state->canBeRead())->toBeFalse()
        ->and($state->storesEvents())->toBeFalse();
})->with('what ClickHouse may lack');

it('leaves pages and laradar:status alone when the floor is mistyped', function (): void {
    config(['laradar.spool.min_free_bytes' => '5GB']);
    app()->forgetInstance(Spool::class);
    $user = User::factory()->create();
    Team::factory()->withMember($user)->create();

    expect(fn () => app(CheckInstallAction::class))->toThrow(InvalidArgumentException::class, 'LARADAR_SPOOL_MIN_FREE_BYTES');
    $this->actingAs($user)->get('/')->assertOk();
    $this->artisan('laradar:status')->assertSuccessful();
    expect(app(SpoolStatus::class)->read()->freeBytes)->toBe($this->freeBytes);
});
