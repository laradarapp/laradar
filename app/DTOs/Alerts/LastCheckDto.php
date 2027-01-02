<?php

declare(strict_types=1);

namespace App\DTOs\Alerts;

use Carbon\CarbonImmutable;

/**
 * When laradar:notify last looked at everything.
 */
final readonly class LastCheckDto
{
    /**
     * @param  CarbonImmutable|null  $at  null before the first time
     * @param  CarbonImmutable  $waitingSince  that time, or before it when this install could first do it
     * @param  bool  $isOverdue  whether that is longer ago than a check that failed now and then explains
     */
    public function __construct(
        public ?CarbonImmutable $at,
        public CarbonImmutable $waitingSince,
        public bool $isOverdue,
    ) {}
}
