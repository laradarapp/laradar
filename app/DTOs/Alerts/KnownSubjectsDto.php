<?php

declare(strict_types=1);

namespace App\DTOs\Alerts;

/**
 * What a read has to leave out, because it was found before. Left out in ClickHouse and not afterwards: many known groups
 * would otherwise fill a limited read, and the one new beside them would never be seen.
 */
final readonly class KnownSubjectsDto
{
    /** How many groups a read returns at most. */
    public const int MOST_READ = 201;

    /** With a time for each they take about 70 KB. ClickHouse refuses a parameter above 128 KB. */
    private const int MOST_BOUND = 1_000;

    /**
     * @param  int  $from  the first hour that counts, in seconds since the epoch
     * @param  array<string, int>  $until  from when each subject counts again, the newest found first
     */
    public function __construct(public int $from, private array $until = []) {}

    /**
     * @return list<string>
     */
    public function subjects(): array
    {
        return array_map(strval(...), array_keys(array_slice($this->until, 0, self::MOST_BOUND, preserve_keys: true)));
    }

    /**
     * @return list<int> for each of subjects(), in the same order
     */
    public function times(): array
    {
        return array_values(array_slice($this->until, 0, self::MOST_BOUND, preserve_keys: true));
    }

    public function areAllBound(): bool
    {
        return count($this->until) <= self::MOST_BOUND;
    }

    public function covers(string $subject, int $hour): bool
    {
        return $hour < ($this->until[$subject] ?? 0);
    }
}
