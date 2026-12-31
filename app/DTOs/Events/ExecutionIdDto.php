<?php

declare(strict_types=1);

namespace App\DTOs\Events;

/**
 * The id of a request, job attempt, command or run of a scheduled task. It is a UUIDv7, so it says when it was made, which
 * is what a read of few days needs. The beacon makes it when the execution starts, and for a request at the latest when it
 * writes the record.
 */
final readonly class ExecutionIdDto
{
    /**
     * As a route pattern.
     */
    public const string PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}';

    private const int DAY = 86_400;

    /**
     * Events are kept for at most 90 days, and one more until all of their day is that old.
     */
    private const int OLDEST_DAYS = 92;

    /**
     * Records may be dated a day ahead, by a clock that is wrong.
     */
    private const int NEWEST_DAYS = 2;

    /**
     * @param  int  $moment  when it was made, in seconds since the epoch
     */
    private function __construct(public string $id, public int $moment) {}

    /**
     * @return self|null null for anything else, and for an id of a time for which nothing can be stored
     */
    public static function from(string $id): ?self
    {
        if (preg_match('/^'.self::PATTERN.'$/D', $id) !== 1) {
            return null;
        }

        $moment = intdiv((int) hexdec(substr($id, 0, 8).substr($id, 9, 4)), 1_000);
        $now = now()->getTimestamp();

        return $moment < $now - self::OLDEST_DAYS * self::DAY || $moment > $now + self::NEWEST_DAYS * self::DAY
            ? null
            : new self($id, $moment);
    }

    /**
     * The days on which the execution itself may be stored: that of the id, and one either side. A request gets its id late,
     * and a task in the background is stored with the time of its end.
     *
     * @return list<string>
     */
    public function days(): array
    {
        return array_map(
            fn (int $days): string => gmdate('Y-m-d', $this->moment + $days * self::DAY),
            [-1, 0, 1],
        );
    }
}
