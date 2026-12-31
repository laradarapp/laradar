<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Enums\Period;

/**
 * What an event page was asked to show.
 */
final readonly class EventPageQueryDto
{
    /**
     * @param  list<Period>  $periods  those that the page offers
     * @param  string|null  $group  the hash of the group that the page is about, or whose row is open on the page of
     *                              all groups
     */
    public function __construct(
        public Period $period,
        public array $periods,
        public TableQueryDto $table,
        public ?string $group = null,
    ) {}

    /**
     * @return array<string, mixed> the props with which every page says and changes its period
     */
    public function periodProps(): array
    {
        return [
            'period' => ['value' => $this->period->value, 'width' => $this->table->window->width, 'now' => now()->getTimestamp()],
            'periods' => array_map(fn (Period $period): string => $period->value, $this->periods),
        ];
    }
}
