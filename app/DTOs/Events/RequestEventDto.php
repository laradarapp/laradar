<?php

declare(strict_types=1);

namespace App\DTOs\Events;

/**
 * One request record, version 1, as specified in tests/Formats.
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
     * Every value is fitted to its column where it has one obvious reading. ClickHouse would store some of the
     * others as a different number, and refuse the rest together with every other row of the insert.
     *
     * This may only ever accept more. If a newer release refused what an older one accepted, an upgrade
     * part-way through a drain batch would lose or double records.
     *
     * @param  array<mixed>  $record
     *
     * @throws UnreadableRecordException
     */
    public static function fromRecord(string $environmentUuid, array $record): self
    {
        if (($record['v'] ?? null) !== 1 || ($record['type'] ?? null) !== 'request') {
            throw new UnreadableRecordException('The record has an unknown version or type.');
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
     * Reads a number without limiting it. PHP decodes an integer beyond 64 bits as a float.
     *
     * @param  array<mixed>  $record
     *
     * @throws UnreadableRecordException
     */
    public static function number(array $record, string $field): int|float
    {
        $value = $record[$field] ?? null;

        if (! is_numeric($value)) {
            throw new UnreadableRecordException("The record's {$field} is missing or not a number.");
        }

        return $value + 0;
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
     * @param  array<mixed>  $record
     *
     * @throws UnreadableRecordException
     */
    private static function integer(array $record, string $field, int $max): int
    {
        return (int) max(0, min($max, self::number($record, $field)));
    }

    /**
     * @param  array<mixed>  $record
     *
     * @throws UnreadableRecordException
     */
    private static function string(array $record, string $field): string
    {
        $value = $record[$field] ?? null;

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            throw new UnreadableRecordException("The record's {$field} is missing or not text.");
        }

        return (string) $value;
    }
}
