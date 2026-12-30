<?php

declare(strict_types=1);

use App\Enums\Period;

it('offers the periods within the retention, and compares only what is kept', function (int $days, array $offered, array $compared): void {
    $periods = Period::offered($days);

    expect(array_column($periods, 'value'))->toBe($offered)
        ->and(array_column(array_filter(
            $periods,
            fn (Period $period): bool => $period->window($days)->previousStart !== null,
        ), 'value'))->toBe($compared);
})->with([
    [1, ['1H', '24H'], ['1H']],
    [7, ['1H', '24H', '7D'], ['1H', '24H']],
    [30, ['1H', '24H', '7D', '14D', '30D'], ['1H', '24H', '7D', '14D']],
    [90, ['1H', '24H', '7D', '14D', '30D', '60D', '90D'], ['1H', '24H', '7D', '14D', '30D']],
]);

it('covers whole buckets that end with the current one', function (string $now, string $period, string $start, string $end, string $previousStart): void {
    $this->travelTo("{$now} UTC");

    $window = Period::from($period)->window(90);

    expect(gmdate('Y-m-d H:i:s', $window->start))->toBe($start)
        ->and(gmdate('Y-m-d H:i:s', $window->end()))->toBe($end)
        ->and(gmdate('Y-m-d H:i:s', $window->previousStart))->toBe($previousStart);
})->with([
    ['2026-12-30 14:02:11', '1H', '2026-12-30 13:03:00', '2026-12-30 14:03:00', '2026-12-30 12:03:00'],
    ['2026-12-30 14:02:11', '24H', '2026-12-29 15:00:00', '2026-12-30 15:00:00', '2026-12-28 15:00:00'],
    ['2026-12-30 14:02:11', '7D', '2026-12-23 18:00:00', '2026-12-30 18:00:00', '2026-12-16 18:00:00'],
    ['2026-12-30 14:02:11', '14D', '2026-12-17 00:00:00', '2026-12-31 00:00:00', '2026-12-03 00:00:00'],
    ['2026-12-30 14:02:11', '30D', '2026-12-01 00:00:00', '2026-12-31 00:00:00', '2026-11-01 00:00:00'],
    'last moment of a day' => ['2026-12-29 23:59:59', '30D', '2026-11-30 00:00:00', '2026-12-30 00:00:00', '2026-10-31 00:00:00'],
    'first moment of a day' => ['2026-12-30 00:00:00', '30D', '2026-12-01 00:00:00', '2026-12-31 00:00:00', '2026-11-01 00:00:00'],
    'first moment of a day, by the hour' => ['2026-12-30 00:00:00', '24H', '2026-12-29 01:00:00', '2026-12-30 01:00:00', '2026-12-28 01:00:00'],
]);

it('has the buckets of its length', function (string $period, int $count, int $width): void {
    $window = Period::from($period)->window(90);

    expect([$window->count, $window->width])->toBe([$count, $width])
        ->and($window->needsRawEvents())->toBe($period === '1H');
})->with([
    ['1H', 60, 60], ['24H', 24, 3_600], ['7D', 28, 21_600], ['14D', 28, 43_200], ['30D', 30, 86_400],
    ['60D', 60, 86_400], ['90D', 90, 86_400],
]);

it('takes anything it does not offer for a day', function (?string $value, int $retentionDays, Period $expected): void {
    expect(Period::fromQuery($value, $retentionDays))->toBe($expected);
})->with([
    'none' => [null, 30, Period::Day],
    'empty' => ['', 30, Period::Day],
    'unknown' => ['3D', 30, Period::Day],
    'no longer offered' => ['90D', 30, Period::Day],
    'offered' => ['30D', 30, Period::ThirtyDays],
    'the shortest retention' => ['24H', 1, Period::Day],
]);
