<?php

declare(strict_types=1);

namespace App\DTOs\Events;

/**
 * The log line, query or outgoing request that is open on the page of an execution, as its address names it. None of them has
 * an id, and several may have the same time, so a line is known by its time and by its place among those of its kind.
 */
final readonly class OpenLineDto
{
    /**
     * How an address calls each kind of line that it can name.
     */
    private const array NAMES = ['log' => 'log', 'query' => 'query', 'outgoing_request' => 'outgoing'];

    /**
     * @param  string  $id  of the line
     * @param  string  $kind  as the timeline has it
     * @param  int  $moment  in microseconds since the epoch, which a time in JavaScript would round
     * @param  int  $position  among the lines of this kind of the execution at that moment, from 0
     */
    private function __construct(public string $id, public string $kind, public int $moment, public int $position) {}

    /**
     * @return self|null null for anything else
     */
    public static function from(string $id): ?self
    {
        // More digits are a time that ClickHouse cannot hold, or a place beyond the end of the list.
        return preg_match('/^('.implode('|', self::NAMES).')\.([0-9]{1,16})\.([0-9]{1,3})$/D', $id, $parts) === 1
            ? new self($id, (string) array_search($parts[1], self::NAMES, true), (int) $parts[2], (int) $parts[3])
            : null;
    }

    /**
     * @param  string  $kind  one of those with a name, as isNamed() says
     */
    public static function idOf(string $kind, int $moment, int $position): string
    {
        return self::NAMES[$kind].".{$moment}.{$position}";
    }

    public static function isNamed(string $kind): bool
    {
        return array_key_exists($kind, self::NAMES);
    }
}
