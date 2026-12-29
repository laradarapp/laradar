<?php

declare(strict_types=1);

namespace App\Services\Spool;

use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The directory that holds accepted batches until ClickHouse has them. The directories are the state:
 * there is no other record of progress.
 *
 * PHP's own warnings are silenced, because Laravel turns each into an exception that hides ours. Every result
 * is checked instead, and the exceptions name the operation and the path.
 */
final readonly class Spool
{
    private const array DIRECTORIES = ['tmp', 'incoming', 'sealing', 'sealed'];

    // The web process and the drainer may run as different users of one group.
    private const int DIRECTORY_MODE = 0770;

    private const int READ_BYTES = 65_536;

    private const int MAX_BODY_BYTES = 9 * 1024 * 1024;

    private const int FILES_PER_DRAIN_BATCH = 10;

    public function __construct(private string $root, private int $minimumFreeBytes) {}

    /**
     * Stores a batch in incoming/. Once this returns, the batch survives a power cut.
     *
     * @param  resource  $body
     *
     * @throws BodyTooLargeException
     * @throws HashMismatchException
     * @throws InsufficientSpaceException
     */
    public function accept(string $environmentUuid, string $batchId, string $contentHash, mixed $body): void
    {
        $this->createDirectories();
        $this->checkFreeSpace();

        $temporary = $this->path('tmp/'.Str::uuid7());

        try {
            $this->write($temporary, $body, $contentHash);
            // Another process may have created incoming/ without having synced it yet.
            $this->sync($this->root);
            $this->rename($temporary, $this->path("incoming/{$environmentUuid}_{$batchId}.gz"));
        } catch (Throwable $exception) {
            @unlink($temporary);

            throw $exception;
        }

        $this->syncDirectory('incoming');
    }

    /**
     * Seals the oldest waiting batches together under a new id. The set of files never changes afterwards,
     * because ClickHouse discards different rows sent under a known id.
     *
     * Files left in sealing/ by an interrupted run are sealed with the rest.
     *
     * @return string|null the sealed directory, or null when nothing is waiting
     */
    public function seal(): ?string
    {
        $this->createDirectories();

        $sealing = $this->files($this->path('sealing'));
        $waiting = $this->files($this->path('incoming'));

        // Batch ids start with a time. Sorting by environment would let one environment hold up the others.
        usort($waiting, fn (string $a, string $b): int => strrchr($a, '_') <=> strrchr($b, '_'));
        $waiting = array_slice($waiting, 0, max(0, self::FILES_PER_DRAIN_BATCH - count($sealing)));

        if ($sealing === [] && $waiting === []) {
            return null;
        }

        // Another process may have created sealing/ and sealed/ without having synced them yet.
        $this->sync($this->root);

        foreach ($waiting as $file) {
            $this->rename($file, $this->path('sealing/'.basename($file)));
        }

        $this->syncDirectory('sealing');
        $this->syncDirectory('incoming');

        $sealed = $this->path('sealed/'.Str::uuid7());

        $this->rename($this->path('sealing'), $sealed);
        $this->syncDirectory('sealed');
        $this->sync($this->root);

        return $sealed;
    }

    /**
     * @return string|null the oldest sealed directory
     */
    public function nextSealed(): ?string
    {
        $this->createDirectories();

        return $this->files($this->path('sealed'))[0] ?? null;
    }

    /**
     * Deletes a sealed directory. Only call this once ClickHouse has all of its rows.
     */
    public function delete(string $sealed): void
    {
        foreach ($this->files($sealed) as $file) {
            if (! @unlink($file)) {
                throw new RuntimeException("Could not delete {$file}.");
            }
        }

        if (! @rmdir($sealed)) {
            throw new RuntimeException("Could not delete {$sealed}.");
        }

        $this->syncDirectory('sealed');
    }

    /**
     * @return list<string> the full paths of everything in a directory, by name
     */
    public function files(string $directory): array
    {
        $names = @scandir($directory);

        if ($names === false) {
            throw new RuntimeException("Could not read {$directory}.");
        }

        return array_map(
            fn (string $name): string => "{$directory}/{$name}",
            array_values(array_filter($names, fn (string $name): bool => ! str_starts_with($name, '.'))),
        );
    }

    private function checkFreeSpace(): void
    {
        $free = @disk_free_space($this->root);

        if ($free === false) {
            throw new RuntimeException("Could not read the free space of {$this->root}.");
        }

        if ($free < $this->minimumFreeBytes) {
            throw new InsufficientSpaceException("Too little free space for {$this->root}.");
        }
    }

    /**
     * @param  resource  $body
     */
    private function write(string $path, mixed $body, string $contentHash): void
    {
        $file = @fopen($path, 'xb');

        if ($file === false) {
            throw new RuntimeException("Could not create {$path}.");
        }

        try {
            $hash = hash_init('sha256');
            $size = 0;

            while (! feof($body)) {
                $bytes = @fread($body, self::READ_BYTES);

                if ($bytes === false) {
                    throw new RuntimeException('Could not read the request body.');
                }

                $size += strlen($bytes);

                if ($size > self::MAX_BODY_BYTES) {
                    throw new BodyTooLargeException('The body is over the size limit.');
                }

                hash_update($hash, $bytes);

                if (@fwrite($file, $bytes) !== strlen($bytes)) {
                    throw new RuntimeException("Could not write every byte to {$path}.");
                }
            }

            if (! hash_equals($contentHash, hash_final($hash))) {
                throw new HashMismatchException('The body does not match its hash.');
            }

            if (! @fflush($file) || ! @fsync($file)) {
                throw new RuntimeException("Could not sync {$path}.");
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * Without syncing the root, a power cut could lose a new incoming/ together with its batches.
     */
    private function createDirectories(): void
    {
        $missing = array_filter(self::DIRECTORIES, fn (string $name): bool => ! is_dir($this->path($name)));

        if ($missing === []) {
            return;
        }

        if (! is_dir($this->root)) {
            $this->createDirectory($this->root);
            $this->sync(dirname($this->root));
        }

        foreach ($missing as $name) {
            $this->createDirectory($this->path($name));
        }

        $this->sync($this->root);
    }

    private function createDirectory(string $path): void
    {
        // Another process may create it at the same moment.
        if (! @mkdir($path, self::DIRECTORY_MODE) && ! is_dir($path)) {
            throw new RuntimeException("Could not create {$path}.");
        }

        // mkdir() is subject to the umask.
        @chmod($path, self::DIRECTORY_MODE);
    }

    private function rename(string $from, string $to): void
    {
        if (! @rename($from, $to)) {
            throw new RuntimeException("Could not move {$from} to {$to}.");
        }
    }

    private function syncDirectory(string $name): void
    {
        $this->sync($this->path($name));
    }

    private function sync(string $directory): void
    {
        $handle = @fopen($directory, 'rb');

        if ($handle === false || ! @fsync($handle)) {
            throw new RuntimeException("Could not sync {$directory}.");
        }

        fclose($handle);
    }

    private function path(string $name): string
    {
        return "{$this->root}/{$name}";
    }
}
