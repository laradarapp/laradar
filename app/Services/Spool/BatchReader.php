<?php

declare(strict_types=1);

namespace App\Services\Spool;

use Generator;
use RuntimeException;

/**
 * Reads the lines of one batch as a stream, within limits that no watcher reaches. A valid token does not make
 * a body safe: 16 KB of gzip can hold 8 million lines.
 */
final readonly class BatchReader
{
    private const int READ_BYTES = 8_192;

    private const int MAX_BYTES = 16 * 1024 * 1024;

    // A batch of 8 MB holds at most about 67,000 of the smallest valid records.
    private const int MAX_LINES = 100_000;

    public function __construct(private SetAsideFile $setAside) {}

    /**
     * Reads a gzip batch, or a .replay file of records that were set aside earlier. Those keep the number of
     * the line they had in their batch.
     *
     * @return Generator<int, string> the lines that are not empty, by number from 1
     *
     * @throws UnreadableBatchException possibly after some lines
     */
    public function lines(string $file): Generator
    {
        if (! str_ends_with($file, '.replay')) {
            yield from $this->inflate($this->piecesOfFile($file));

            return;
        }

        foreach ($this->setAside->entries($file) as $entry) {
            if ($entry['line'] === SetAsideFile::WHOLE_BATCH) {
                yield from $this->inflate($this->piecesOf($entry['data']));
            } else {
                yield $entry['line'] => $entry['data'];
            }
        }
    }

    /**
     * The size of the gzip that lines() reads, which is the same when a batch that was set aside whole is replayed.
     *
     * @return int|null null for a .replay file of single records, whose batch is gone
     */
    public function compressedBytes(string $file): ?int
    {
        if (str_ends_with($file, '.replay')) {
            foreach ($this->setAside->entries($file) as $entry) {
                // A whole batch is the only entry of its file.
                return $entry['line'] === SetAsideFile::WHOLE_BATCH ? strlen($entry['data']) : null;
            }

            return null;
        }

        $bytes = @filesize($file);

        return $bytes === false ? throw new RuntimeException("Could not read {$file}.") : $bytes;
    }

    /**
     * PHP's gz* file functions stop silently at damaged or missing data, which would lose records.
     *
     * @param  Generator<string>  $pieces
     * @return Generator<int, string>
     */
    private function inflate(Generator $pieces): Generator
    {
        $inflate = inflate_init(ZLIB_ENCODING_GZIP);
        $compressedBytes = 0;
        $bytes = 0;
        $number = 0;
        $buffer = '';

        foreach ($pieces as $piece) {
            $text = @inflate_add($inflate, $piece);

            if ($text === false) {
                throw new UnreadableBatchException("The batch is damaged after line {$number}.");
            }

            $compressedBytes += strlen($piece);
            $bytes += strlen($text);

            if ($bytes > self::MAX_BYTES) {
                throw new UnreadableBatchException('The batch is over 16 MB when decompressed.');
            }

            // Scanned in place. Splitting it into an array would exhaust the memory with many short lines.
            $searchFrom = strlen($buffer);
            $buffer .= $text;
            $start = 0;

            while (($end = strpos($buffer, "\n", max($start, $searchFrom))) !== false) {
                $this->checkLineCount(++$number);

                if ($end > $start) {
                    yield $number => substr($buffer, $start, $end - $start);
                }

                $start = $end + 1;
            }

            if ($start > 0) {
                $buffer = substr($buffer, $start);
            }
        }

        // Bytes after the end of the gzip member would otherwise be ignored.
        if (inflate_get_status($inflate) !== ZLIB_STREAM_END || inflate_get_read_len($inflate) !== $compressedBytes) {
            throw new UnreadableBatchException("The batch is damaged after line {$number}.");
        }

        // The last line may have no newline.
        if ($buffer !== '') {
            $this->checkLineCount(++$number);

            yield $number => $buffer;
        }
    }

    private function checkLineCount(int $number): void
    {
        if ($number > self::MAX_LINES) {
            throw new UnreadableBatchException('The batch has more than 100,000 lines.');
        }
    }

    /**
     * @return Generator<string>
     */
    private function piecesOfFile(string $file): Generator
    {
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Could not open {$file}.");
        }

        try {
            while (! feof($handle)) {
                $piece = @fread($handle, self::READ_BYTES);

                if ($piece === false) {
                    throw new RuntimeException("Could not read {$file}.");
                }

                // Adding nothing after the end would start a new gzip member.
                if ($piece !== '') {
                    yield $piece;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return Generator<string>
     */
    private function piecesOf(string $data): Generator
    {
        for ($offset = 0; $offset < strlen($data); $offset += self::READ_BYTES) {
            yield substr($data, $offset, self::READ_BYTES);
        }
    }
}
