<?php

declare(strict_types=1);

namespace App\Services\Spool;

use Generator;
use JsonException;
use RuntimeException;

/**
 * Reads the records of one gzip batch as a stream. Its messages name the file and line but never the
 * content, because they are logged.
 */
final readonly class BatchReader
{
    private const int READ_BYTES = 8_192;

    /**
     * @return Generator<int, array<string, mixed>> the records by line number
     */
    public function records(string $file): Generator
    {
        $name = basename($file);

        foreach ($this->lines($file, $name) as $number => $line) {
            // An empty chunk becomes an empty line in the batch.
            if ($line === '') {
                continue;
            }

            try {
                $record = json_decode($line, associative: true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException("Line {$number} of {$name} is not valid JSON.");
            }

            if (! is_array($record)) {
                throw new RuntimeException("Line {$number} of {$name} is not a JSON object.");
            }

            yield $number => $record;
        }
    }

    /**
     * PHP's gz* file functions stop silently at damaged or missing data, which would lose records.
     *
     * @return Generator<int, string>
     */
    private function lines(string $file, string $name): Generator
    {
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Could not open {$name}.");
        }

        try {
            $inflate = inflate_init(ZLIB_ENCODING_GZIP);
            $compressedBytes = 0;
            $number = 0;
            $rest = '';

            while (! feof($handle)) {
                $bytes = @fread($handle, self::READ_BYTES);
                $text = $bytes === false ? false : @inflate_add($inflate, $bytes);

                if ($text === false) {
                    throw new RuntimeException("{$name} is damaged after line {$number}.");
                }

                $compressedBytes += strlen($bytes);
                $lines = explode("\n", $rest.$text);
                $rest = array_pop($lines);

                foreach ($lines as $line) {
                    yield ++$number => $line;
                }
            }

            // Bytes after the end of the gzip member would otherwise be ignored.
            if (inflate_get_status($inflate) !== ZLIB_STREAM_END || inflate_get_read_len($inflate) !== $compressedBytes) {
                throw new RuntimeException("{$name} is damaged after line {$number}.");
            }

            yield ++$number => $rest;
        } finally {
            fclose($handle);
        }
    }
}
