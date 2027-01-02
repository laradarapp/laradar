<?php

declare(strict_types=1);

namespace App\Services\Spool;

use App\DTOs\Ingest\SpoolStatusDto;
use Closure;
use Generator;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Tells how far behind the drainer is, from the files in the spool alone. Every signed-in page asks, so it never
 * sorts, never writes and never talks to ClickHouse.
 */
final readonly class SpoolStatus
{
    /**
     * @param  Closure|null  $freeBytes  for tests: what disk_free_space() would answer
     */
    public function __construct(
        #[Config('laradar.spool.path')] private string $root,
        private ?Closure $freeBytes = null,
    ) {}

    /**
     * @param  int|null  $limit  stop counting waiting batches, and quarantined ones, at this many each
     */
    public function read(?int $limit = null): SpoolStatusDto
    {
        $this->checkAccess();

        $waiting = 0;
        $bytes = 0;
        $oldest = null;

        foreach ($this->waiting() as $file) {
            if ($waiting === $limit) {
                break;
            }

            $stat = @stat($file);

            // The drainer moved or deleted it meanwhile.
            if ($stat === false) {
                continue;
            }

            $waiting++;
            $bytes += $stat['size'];
            // Renames keep this time, so it is when Laradar received the batch.
            $oldest = min($oldest ?? $stat['mtime'], $stat['mtime']);
        }

        $quarantined = 0;

        foreach ($this->quarantined() as $path) {
            if ($quarantined === $limit) {
                break;
            }

            $quarantined++;
        }

        $free = $this->freeBytes();

        return new SpoolStatusDto(
            waiting: $waiting,
            waitingBytes: $bytes,
            oldestAgeSeconds: $oldest === null ? null : max(0, (int) now()->timestamp - $oldest),
            quarantined: $quarantined,
            isFull: $this->isFull($free),
            freeBytes: $free,
        );
    }

    /**
     * Whether the drainer waits for free space. null when that cannot be read, but a spool that does not exist yet is not
     * full.
     */
    private function isFull(int|float|null $free): ?bool
    {
        if ($free === null) {
            return file_exists($this->root) ? null : false;
        }

        return $free < Spool::RESERVE_BYTES;
    }

    private function freeBytes(): int|float|null
    {
        $free = $this->freeBytes === null ? @disk_free_space($this->root) : ($this->freeBytes)();

        return $free === false ? null : $free;
    }

    /**
     * To PHP, a file in a directory that may not be entered does not exist. Without this check, a spool that is out
     * of reach would look empty.
     */
    private function checkAccess(): void
    {
        clearstatcache();

        if (file_exists($this->root)) {
            $isAccessible = is_dir($this->root) && is_readable($this->root) && is_executable($this->root);
        } else {
            $ancestor = dirname($this->root);

            while (! file_exists($ancestor) && $ancestor !== dirname($ancestor)) {
                $ancestor = dirname($ancestor);
            }

            $isAccessible = is_executable($ancestor);
        }

        if (! $isAccessible) {
            throw new RuntimeException("Could not read {$this->root}.");
        }
    }

    /**
     * @return Generator<string>
     */
    private function waiting(): Generator
    {
        foreach ($this->entries('sealed') as $drainBatch) {
            yield from $this->batches("sealed/{$drainBatch}");
        }

        yield from $this->batches('sealing');
        yield from $this->batches('incoming');
    }

    /**
     * @return Generator<string> the full paths, without decisions and markers
     */
    private function batches(string $directory): Generator
    {
        foreach ($this->entries($directory) as $name) {
            if (str_ends_with($name, '.gz') || str_ends_with($name, '.replay')) {
                yield "{$this->root}/{$directory}/{$name}";
            }
        }
    }

    /**
     * @return Generator<string> the names of whole drain batches, then of files with records that were set aside
     */
    private function quarantined(): Generator
    {
        foreach ($this->entries('quarantine') as $name) {
            if (Str::isUuid($name)) {
                yield $name;
            }
        }

        foreach ($this->entries('quarantine/records') as $name) {
            if (str_ends_with($name, '.set-aside')) {
                yield $name;
            }
        }
    }

    /**
     * @return Generator<string> the names in a directory, without unfinished writes. A missing one is empty
     */
    private function entries(string $directory): Generator
    {
        $path = "{$this->root}/{$directory}";
        $handle = @opendir($path);

        if ($handle === false) {
            clearstatcache(true, $path);

            if (file_exists($path)) {
                throw new RuntimeException("Could not read {$path}.");
            }

            return;
        }

        try {
            while (($name = readdir($handle)) !== false) {
                if (! str_starts_with($name, '.')) {
                    yield $name;
                }
            }
        } finally {
            closedir($handle);
        }
    }
}
