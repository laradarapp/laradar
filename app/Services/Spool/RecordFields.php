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
    public const int MAX_SERVER_BYTES = 255;

    // The end of 2149-06-06, the last day of the Date that partitions the tables. Later days would wrap.
    private const int MAX_TIMESTAMP = 5_662_310_399_999_999;

    private const array EXECUTION_TYPES = ['request', 'job', 'command', 'scheduled_task'];

    private const int MAX_NAME_BYTES = 2_100;

    private const int MAX_FRAMES = 50;

    private const int MAX_FRAMES_BYTES = 65_536;

    private const int MAX_LINE = 4_294_967_295;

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
     * @return string the name of an execution as it is stored with the events that it made
     */
    public static function executionName(string|int|float $name): string
    {
        return self::cut($name, self::MAX_NAME_BYTES);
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

    /*
     * The readers below are for the optional fields that were added to version 1 later, and never throw. Earlier releases
     * ignored these names, so they accepted anything there, and a fault in such a field must not cost the record.
     */

    /**
     * @return string text or a number, cut to its maximum between two characters. Empty for anything else
     */
    public function lenientText(string $field, int $maxBytes): string
    {
        return self::cut($this->record[$field] ?? null, $maxBytes);
    }

    /**
     * @return int a number fitted to its range, or 0 for anything else
     */
    public function lenientInteger(string $field, int $max): int
    {
        return self::fit($this->record[$field] ?? null, $max);
    }

    /**
     * What ran the event.
     *
     * @return array{string, string} its type and name. Both are empty when they are not recorded or cannot be used. The name
     *                               alone is empty for a request without a known route
     */
    public function caller(): array
    {
        $type = $this->record['execution_type'] ?? null;
        $name = $this->record['execution_name'] ?? null;

        // A type without a usable name would read as a request without a route.
        if (! in_array($type, self::EXECUTION_TYPES, true) || ! (is_string($name) || is_int($name) || is_float($name))) {
            return ['', ''];
        }

        return [$type, self::executionName($name)];
    }

    /**
     * The stack of an exception, with nothing in it but the four specified fields of each frame. A frame without all four, or
     * with one of another type, is left out: filled in, a few bytes would become many, and a batch of such records could take
     * more memory than ClickHouse has.
     *
     * @return string a JSON list that is never longer than the one in the record, or empty when there is no frame that can be used
     */
    public function frames(): string
    {
        $frames = $this->record['frames'] ?? null;

        if (! is_array($frames) || ! array_is_list($frames)) {
            return '';
        }

        $encoded = [];
        // The brackets. Each frame after the first also has a comma.
        $bytes = 2;

        foreach ($frames as $frame) {
            if (! is_array($frame) || ! is_string($frame['file'] ?? null) || ! is_int($frame['line'] ?? null)
                || ! is_string($frame['class'] ?? null) || ! is_string($frame['function'] ?? null)) {
                continue;
            }

            // Nothing is escaped that a record may hold unescaped, or the text could become longer than it was.
            $text = json_encode([
                'file' => self::cut($frame['file'], 1_024),
                'line' => self::fit($frame['line'], self::MAX_LINE),
                'class' => self::cut($frame['class'], 512),
                'function' => self::cut($frame['function'], 255),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS);
            $bytes += strlen((string) $text) + ($encoded === [] ? 0 : 1);

            if ($text === false || $bytes > self::MAX_FRAMES_BYTES) {
                break;
            }

            $encoded[] = $text;

            if (count($encoded) === self::MAX_FRAMES) {
                break;
            }
        }

        return $encoded === [] ? '' : '['.implode(',', $encoded).']';
    }

    private static function cut(mixed $value, int $maxBytes): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? mb_strcut((string) $value, 0, $maxBytes, 'UTF-8') : '';
    }

    private static function fit(mixed $value, int $max): int
    {
        return is_numeric($value) ? (int) max(0, min($max, $value + 0)) : 0;
    }
}
