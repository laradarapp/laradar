<?php

declare(strict_types=1);

namespace App\DTOs\Environments;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The days and months, in UTC, by which the events of an environment are counted. Times are seconds since the epoch.
 */
final readonly class MonthsDto
{
    // As long as receipts are kept for certain, whatever the retention of events.
    private const int RECEIPT_DAYS = 90;

    private const int RECENT_DAYS = 30;

    /**
     * @param  int  $since  before this nothing is read
     * @param  string  $thisMonth  such as "2026-12"
     * @param  int  $lastMonthSoFar  the same moment of last month as now is of this one
     * @param  list<string>  $recentDays  such as "2026-12-30", which is the last one if it is today
     */
    private function __construct(
        public int $since,
        public string $thisMonth,
        public string $lastMonth,
        public int $lastMonthSoFar,
        public array $recentDays,
    ) {}

    public static function at(DateTimeInterface $now): self
    {
        $now = CarbonImmutable::instance($now)->utc();
        $today = $now->startOfDay();
        $thisMonth = $now->startOfMonth();
        $lastMonth = $thisMonth->subMonth();

        return new self(
            since: $today->subDays(self::RECEIPT_DAYS)->getTimestamp(),
            thisMonth: $thisMonth->format('Y-m'),
            lastMonth: $lastMonth->format('Y-m'),
            // Last month may be shorter, and is over then.
            lastMonthSoFar: min(
                $lastMonth->getTimestamp() + $now->getTimestamp() - $thisMonth->getTimestamp(),
                $thisMonth->getTimestamp(),
            ),
            recentDays: array_map(
                fn (int $daysAgo): string => $today->subDays($daysAgo)->format('Y-m-d'),
                range(self::RECENT_DAYS - 1, 0),
            ),
        );
    }
}
