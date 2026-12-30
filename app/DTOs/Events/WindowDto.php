<?php

declare(strict_types=1);

namespace App\DTOs\Events;

/**
 * The time that an event page covers, in buckets of equal width. All times are seconds since the epoch.
 */
final readonly class WindowDto
{
    /**
     * @param  int  $width  of a bucket, in seconds
     * @param  int|null  $previousStart  of the window of the same length just before, or null if there is no comparison
     */
    public function __construct(
        public int $start,
        public int $width,
        public int $count,
        public ?int $previousStart,
    ) {}

    /**
     * @return int the first second after the window
     */
    public function end(): int
    {
        return $this->start + $this->count * $this->width;
    }

    /**
     * The summary holds whole hours, so narrower buckets have to be computed from the events themselves.
     */
    public function needsRawEvents(): bool
    {
        return $this->width < 3_600;
    }
}
