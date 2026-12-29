<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use RuntimeException;

/**
 * One request record, version 1, as specified in tests/Formats. Its messages name the field but never the
 * value, because they are logged.
 */
final readonly class RequestEventDto
{
    // The end of 2149-06-06, the last day of the Date that partitions the table. Later days would wrap.
    private const int MAX_TIMESTAMP = 5_662_310_399_999_999;

    private const int MAX_STATUS = 65_535;

    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public int $duration,
        public string $method,
        public string $domain,
        public string $path,
        public int $status,
    ) {}

    /**
     * The environment comes from the ingest token through the file name. Nothing in the record can change it.
     *
     * Integers are limited to the range of their column. ClickHouse would store some of the others as a
     * different number, and refuse the rest together with every other row of the insert.
     *
     * @param  array<string, mixed>  $record
     */
    public static function fromRecord(string $environmentUuid, array $record): self
    {
        if (($record['v'] ?? null) !== 1 || ($record['type'] ?? null) !== 'request') {
            throw new RuntimeException('The record has an unknown version or type.');
        }

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: self::integer($record, 'timestamp', self::MAX_TIMESTAMP),
            traceId: self::string($record, 'trace_id'),
            executionId: self::string($record, 'execution_id'),
            duration: self::integer($record, 'duration', PHP_INT_MAX),
            method: self::string($record, 'method'),
            domain: self::string($record, 'domain'),
            path: self::string($record, 'path'),
            status: self::integer($record, 'status', self::MAX_STATUS),
        );
    }

    /**
     * @return array<string, int|string> the values by column of request_events
     */
    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'group_hash' => hash('xxh128', "{$this->method}\0{$this->domain}\0{$this->path}"),
            'timestamp' => gmdate('Y-m-d H:i:s', intdiv($this->timestamp, 1_000_000))
                .sprintf('.%06d', $this->timestamp % 1_000_000),
            'trace_id' => $this->traceId,
            'execution_id' => $this->executionId,
            'duration' => $this->duration,
            'method' => $this->method,
            'domain' => $this->domain,
            'path' => $this->path,
            'status' => $this->status,
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private static function integer(array $record, string $field, int $max): int
    {
        $value = $record[$field] ?? null;

        // PHP decodes an integer beyond 64 bits, or one written as 200.0, as a float.
        if (! is_int($value) && ! (is_float($value) && floor($value) === $value)) {
            throw new RuntimeException("The record's {$field} is missing or not an integer.");
        }

        return (int) max(0, min($max, $value));
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private static function string(array $record, string $field): string
    {
        $value = $record[$field] ?? null;

        return is_string($value) ? $value : throw new RuntimeException("The record's {$field} is missing or not a string.");
    }
}
