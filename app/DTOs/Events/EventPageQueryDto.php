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
     */
    public function __construct(
        public Period $period,
        public array $periods,
        public TableQueryDto $table,
    ) {}
}
