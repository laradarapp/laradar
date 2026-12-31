<?php

declare(strict_types=1);

namespace App\DTOs\Events;

/**
 * The exception whose line is open on a page, as its address names it. Each such page fixes the group or the execution, and a
 * line adds the other one and the time.
 */
final readonly class OpenExceptionDto
{
    /**
     * @param  string  $id  of the line
     * @param  string  $key  the id of the execution on the page of a group, and the hash of the group on that of an execution
     * @param  int  $moment  in microseconds since the epoch, which a time in JavaScript would round
     */
    private function __construct(public string $id, public string $key, public int $moment) {}

    /**
     * @param  string  $pattern  of the key
     * @return self|null null for anything else
     */
    public static function from(string $id, string $pattern): ?self
    {
        // More digits are a time that ClickHouse cannot hold.
        return preg_match("/^({$pattern})\.([0-9]{1,16})$/D", $id, $parts) === 1 ? new self($id, $parts[1], (int) $parts[2]) : null;
    }

    public static function idOf(string $key, int $moment): string
    {
        return "{$key}.{$moment}";
    }
}
