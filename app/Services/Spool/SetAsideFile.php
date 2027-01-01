<?php

declare(strict_types=1);

namespace App\Services\Spool;

use Generator;
use RuntimeException;

/**
 * The records of one batch that could not be read, one JSON object per line in the order of the batch:
 * {"line": 7, "reason": "...", "data": "<base64 of the exact bytes>"}.
 *
 * The line counts from 1. A batch that cannot be read at all is a single entry with line 0 and the whole gzip as
 * its data. An entry can hold 16 MB, so entries are written and read one at a time.
 */
final readonly class SetAsideFile
{
    public const int WHOLE_BATCH = 0;

    // A multiple of 3, so that the encoded pieces join without padding between them.
    private const int BYTES_PER_PIECE = 3 * 65_536;

    private const string END = "\"}\n";

    /**
     * @param  resource  $file
     */
    public function append(mixed $file, int $line, string $reason, string $data): void
    {
        $this->write($file, $this->start($line, $reason));

        for ($offset = 0; $offset < strlen($data); $offset += self::BYTES_PER_PIECE) {
            $this->write($file, base64_encode(substr($data, $offset, self::BYTES_PER_PIECE)));
        }

        $this->write($file, self::END);
    }

    /**
     * @return int how many bytes append() writes for this entry
     */
    public function entryBytes(int $line, string $reason, string $data): int
    {
        return strlen($this->start($line, $reason)) + 4 * intdiv(strlen($data) + 2, 3) + strlen(self::END);
    }

    /**
     * @return Generator<array{line: int, reason: string, data: string}>
     */
    public function entries(string $path): Generator
    {
        foreach ($this->encodedEntries($path) as $entry) {
            $data = base64_decode($entry['data'], strict: true);

            if ($data === false) {
                throw $this->damaged($path);
            }

            yield [...$entry, 'data' => $data];
        }
    }

    /**
     * @return list<int>
     */
    public function lineNumbers(string $path): array
    {
        $numbers = [];

        foreach ($this->encodedEntries($path) as $entry) {
            $numbers[] = $entry['line'];
        }

        return $numbers;
    }

    /**
     * @return Generator<array{line: int, reason: string, data: string}> with the data still encoded
     */
    private function encodedEntries(string $path): Generator
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            throw new RuntimeException("Could not open {$path}.");
        }

        try {
            while (($json = @fgets($file)) !== false) {
                $entry = json_decode($json, associative: true);
                unset($json);

                if (! is_int($entry['line'] ?? null) || ! is_string($entry['reason'] ?? null) || ! is_string($entry['data'] ?? null)) {
                    throw $this->damaged($path);
                }

                yield $entry;
            }

            if (! feof($file)) {
                throw new RuntimeException("Could not read {$path}.");
            }
        } finally {
            fclose($file);
        }
    }

    private function start(int $line, string $reason): string
    {
        return sprintf('{"line":%d,"reason":%s,"data":"', $line, json_encode($reason, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  resource  $file
     */
    private function write(mixed $file, string $bytes): void
    {
        if (@fwrite($file, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Could not write a set-aside file.');
        }
    }

    private function damaged(string $path): RuntimeException
    {
        return new RuntimeException("{$path} is not a set-aside file.");
    }
}
