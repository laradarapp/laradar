<?php

declare(strict_types=1);

namespace App\DTOs\Alerts;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;

/**
 * When laradar:notify last looked at everything.
 */
final readonly class LastCheckDto
{
    /** In words, such as "25 minutes ago" or "never". */
    public string $age;

    /**
     * @param  CarbonImmutable|null  $at  null before the first time
     * @param  bool  $isOverdue  whether that is longer ago than a check that failed now and then explains. Before the first time
     *                           it counts from when this install could first do it
     */
    public function __construct(public ?CarbonImmutable $at, public bool $isOverdue)
    {
        $this->age = $at === null
            ? 'never'
            : CarbonInterval::seconds(max(0, now()->getTimestamp() - $at->getTimestamp()))->cascade()->forHumans(['parts' => 1]).' ago';
    }
}
