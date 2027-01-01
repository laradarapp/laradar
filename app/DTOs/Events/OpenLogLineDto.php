<?php

declare(strict_types=1);

namespace App\DTOs\Events;

/**
 * The log line that is open on the page of an execution, as its address names it. Log lines have no id, and several may have
 * the same time, so a line is known by its time and by its place among those.
 */
final readonly class OpenLogLineDto
{
    /**
     * @param  string  $id  of the line
     * @param  int  $moment  in microseconds since the epoch, which a time in JavaScript would round
     * @param  int  $position  among the log lines of the execution at that moment, from 0
     */
    private function __construct(public string $id, public int $moment, public int $position) {}

    /**
     * @return self|null null for anything else
     */
    public static function from(string $id): ?self
    {
        // More digits are a time that ClickHouse cannot hold, or a place beyond the end of the list.
        return preg_match('/^log\.([0-9]{1,16})\.([0-9]{1,3})$/D', $id, $parts) === 1
            ? new self($id, (int) $parts[1], (int) $parts[2])
            : null;
    }

    public static function idOf(int $moment, int $position): string
    {
        return "log.{$moment}.{$position}";
    }
}
