<?php

declare(strict_types=1);

use App\DTOs\Environments\MonthsDto;
use Carbon\CarbonImmutable;

it('compares with the same moment of last month, which never passes its end', function (
    string $now, string $thisMonth, string $lastMonth, string $lastMonthSoFar,
): void {
    $months = MonthsDto::at(new DateTimeImmutable($now));

    expect($months->thisMonth)->toBe($thisMonth)
        ->and($months->lastMonth)->toBe($lastMonth)
        ->and(CarbonImmutable::createFromTimestampUTC($months->lastMonthSoFar)->format('Y-m-d H:i:s'))->toBe($lastMonthSoFar);
})->with([
    'within a month' => ['2026-12-29 14:05:06', '2026-12', '2026-11', '2026-11-29 14:05:06'],
    'after the end of a shorter month' => ['2026-03-31 12:00:00', '2026-03', '2026-02', '2026-03-01 00:00:00'],
    'the last day of a shorter month' => ['2026-03-28 12:00:00', '2026-03', '2026-02', '2026-02-28 12:00:00'],
    'the first of January' => ['2026-01-01 00:00:00', '2026-01', '2025-12', '2025-12-01 00:00:00'],
    'a leap day' => ['2028-02-29 23:59:59', '2028-02', '2028-01', '2028-01-29 23:59:59'],
    'the day after a leap day' => ['2028-03-29 01:00:00', '2028-03', '2028-02', '2028-02-29 01:00:00'],
    'another time zone' => ['2026-12-01 00:30:00 +01:00', '2026-11', '2026-10', '2026-10-30 23:30:00'],
]);

it('lists 30 days up to today, and reads 90', function (): void {
    $months = MonthsDto::at(new DateTimeImmutable('2026-03-05 12:00:00'));

    expect($months->recentDays)->toHaveCount(30)
        ->and($months->recentDays[0])->toBe('2026-02-04')
        ->and($months->recentDays[29])->toBe('2026-03-05')
        ->and(CarbonImmutable::createFromTimestampUTC($months->since)->format('Y-m-d H:i:s'))->toBe('2025-12-05 00:00:00');
});
