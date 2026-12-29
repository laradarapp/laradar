<?php

declare(strict_types=1);

namespace App\Services\Spool;

use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The directory that holds accepted batches until ClickHouse has them. The directories are the state:
 * there is no other record of progress.
 */
final readonly class Spool
{
    private const array DIRECTORIES = ['tmp', 'incoming', 'sealing', 'sealed'];

    // The web process and the drainer may run as different users of one group.
    private const int DIRECTORY_MODE = 0770;

    private const int READ_BYTES = 65_536;

    public function __construct(private string $root) {}

    /**
     * Stores a batch in incoming/. Once this returns, the batch survives a power cut.
     *
     * @param  resource  $body
     *
     * @throws HashMismatchException
     */
    public function accept(string $environmentUuid, string $batchId, string $contentHash, mixed $body): void
    {
        $this->createDirectories();

        $temporary = $this->path('tmp/'.Str::uuid7());

        try {
            $this->write($temporary, $body, $contentHash);
            $this->rename($temporary, $this->path("incoming/{$environmentUuid}_{$batchId}.gz"));
        } catch (Throwable $exception) {
            if (is_file($temporary)) {
                unlink($temporary);
            }

            throw $exception;
        }

        $this->syncDirectory('incoming');
    }

    /**
     * @param  resource  $body
     */
    private function write(string $path, mixed $body, string $contentHash): void
    {
        $file = fopen($path, 'xb');

        if ($file === false) {
            throw new RuntimeException("Could not create {$path}.");
        }

        try {
            $hash = hash_init('sha256');

            while (! feof($body)) {
                $bytes = fread($body, self::READ_BYTES);

                if ($bytes === false) {
                    throw new RuntimeException('Could not read the request body.');
                }

                hash_update($hash, $bytes);

                if (fwrite($file, $bytes) !== strlen($bytes)) {
                    throw new RuntimeException("Could not write every byte to {$path}.");
                }
            }

            if (! hash_equals($contentHash, hash_final($hash))) {
                throw new HashMismatchException('The body does not match its hash.');
            }

            if (! fflush($file) || ! fsync($file)) {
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
        if (! rename($from, $to)) {
            throw new RuntimeException("Could not move {$from} to {$to}.");
        }
    }

    private function syncDirectory(string $name): void
    {
        $this->sync($this->path($name));
    }

    private function sync(string $directory): void
    {
        $handle = fopen($directory, 'rb');

        if ($handle === false || ! fsync($handle)) {
            throw new RuntimeException("Could not sync {$directory}.");
        }

        fclose($handle);
    }

    private function path(string $name): string
    {
        return "{$this->root}/{$name}";
    }
}
