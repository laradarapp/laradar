<?php

declare(strict_types=1);

namespace App\Enums;

use App\DTOs\Events\WindowDto;

/**
 * How far back an event page looks. The values are part of links that people share.
 */
enum Period: string
{
    case Hour = '1H';
    case Day = '24H';
    case SevenDays = '7D';
    case FourteenDays = '14D';
    case ThirtyDays = '30D';
    case SixtyDays = '60D';
    case NinetyDays = '90D';

    private const int MINUTE = 60;

    private const int HOUR = 3_600;

    private const int DAY = 86_400;

    /**
     * @return list<self> the periods for which events are kept, shortest first
     */
    public static function offered(int $retentionDays): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $period): bool => $period->seconds() <= $retentionDays * self::DAY,
        ));
    }

    /**
     * Anything unknown, or no longer offered, is the default. An old link must still open.
     */
    public static function fromQuery(?string $value, int $retentionDays): self
    {
        $period = self::tryFrom($value ?? '');

        return in_array($period, self::offered($retentionDays), true) ? $period : self::Day;
    }

    /**
     * Whole buckets in UTC, of which the last is the current, partly filled one.
     */
    public function window(int $retentionDays): WindowDto
    {
        [$count, $width] = $this->buckets();
        $start = intdiv(now()->getTimestamp(), $width) * $width - ($count - 1) * $width;

        return new WindowDto(
            start: $start,
            width: $width,
            count: $count,
            // A comparison with days that are partly deleted would show growth that never happened.
            previousStart: 2 * $this->seconds() <= $retentionDays * self::DAY ? $start - $this->seconds() : null,
        );
    }

    private function seconds(): int
    {
        [$count, $width] = $this->buckets();

        return $count * $width;
    }

    /**
     * @return array{int, int} their number, and the width of each in seconds
     */
    private function buckets(): array
    {
        return match ($this) {
            self::Hour => [60, self::MINUTE],
            self::Day => [24, self::HOUR],
            self::SevenDays => [28, 6 * self::HOUR],
            self::FourteenDays => [28, 12 * self::HOUR],
            self::ThirtyDays => [30, self::DAY],
            self::SixtyDays => [60, self::DAY],
            self::NinetyDays => [90, self::DAY],
        };
    }
}
