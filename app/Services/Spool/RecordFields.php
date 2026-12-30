<?php

declare(strict_types=1);

namespace App\Services\Spool;

use App\DTOs\Events\UnreadableRecordException;

/**
 * Reads the fields of one record, version 1, as specified in tests/Formats.
 *
 * Every value is fitted to its column where it has one obvious reading. ClickHouse would store some of the
 * others as a different number, and refuse the rest together with every other row of the insert.
 *
 * This may only ever accept more. If a newer release refused what an older one accepted, an upgrade
 * part-way through a drain batch would lose or double records.
 */
final readonly class RecordFields
{
    // The end of 2149-06-06, the last day of the Date that partitions the tables. Later days would wrap.
    private const int MAX_TIMESTAMP = 5_662_310_399_999_999;

    /**
     * @param  array<mixed>  $record
     */
    private function __construct(private array $record) {}

    /**
     * @param  array<mixed>  $record
     *
     * @throws UnreadableRecordException when the record is of another type or version
     */
    public static function of(array $record, string $type): self
    {
        if (($record['v'] ?? null) !== 1 || ($record['type'] ?? null) !== $type) {
            throw self::unknown();
        }

        return new self($record);
    }

    public static function unknown(): UnreadableRecordException
    {
        return new UnreadableRecordException('The record has an unknown version or type.');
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
     * @param  int  $timestamp  microseconds since the epoch
     * @return string the same time as ClickHouse reads it
     */
    public static function toColumn(int $timestamp): string
    {
        return gmdate('Y-m-d H:i:s', intdiv($timestamp, 1_000_000)).sprintf('.%06d', $timestamp % 1_000_000);
    }

    /**
     * @throws UnreadableRecordException
     */
    public function timestamp(): int
    {
        return $this->integer('timestamp', self::MAX_TIMESTAMP);
    }

    /**
     * @throws UnreadableRecordException
     */
    public function integer(string $field, int $max = PHP_INT_MAX): int
    {
        return (int) max(0, min($max, self::number($this->record, $field)));
    }

    /**
     * @return int|null null when the field is missing or null
     *
     * @throws UnreadableRecordException
     */
    public function optionalInteger(string $field): ?int
    {
        return isset($this->record[$field]) ? $this->integer($field) : null;
    }

    /**
     * @throws UnreadableRecordException
     */
    public function string(string $field): string
    {
        $value = $this->record[$field] ?? null;

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            throw new UnreadableRecordException("The record's {$field} is missing or not text.");
        }

        return (string) $value;
    }

    /**
     * @return string empty when the field is missing or null
     *
     * @throws UnreadableRecordException
     */
    public function optionalString(string $field): string
    {
        return isset($this->record[$field]) ? $this->string($field) : '';
    }

    /**
     * @param  list<string>  $values  the only ones allowed
     *
     * @throws UnreadableRecordException
     */
    public function choice(string $field, array $values): string
    {
        $value = $this->string($field);

        if (! in_array($value, $values, true)) {
            throw new UnreadableRecordException("The record's {$field} is unknown.");
        }

        return $value;
    }

    /**
     * @throws UnreadableRecordException
     */
    public function boolean(string $field): bool
    {
        return match ($this->record[$field] ?? null) {
            true, 1 => true,
            false, 0 => false,
            default => throw new UnreadableRecordException("The record's {$field} is missing or not true or false."),
        };
    }

    /**
     * @return array<mixed> a JSON object or list
     *
     * @throws UnreadableRecordException
     */
    public function object(string $field): array
    {
        $value = $this->record[$field] ?? null;

        if (! is_array($value)) {
            throw new UnreadableRecordException("The record's {$field} is missing or not an object.");
        }

        return $value;
    }
}
