<?php

declare(strict_types=1);

namespace App\DTOs\Alerts;

use App\Enums\AlertTrigger;
use App\Models\AlertRule;
use Carbon\CarbonImmutable;

/**
 * What counts as a problem in one environment for one trigger, whether somebody has changed it or not.
 */
final readonly class RuleDto
{
    /**
     * @param  CarbonImmutable  $watchedSince  nothing before this is told
     * @param  CarbonImmutable|null  $changedAt  when only its threshold was changed since
     */
    public function __construct(
        public AlertTrigger $trigger,
        public bool $isOn,
        public int $threshold,
        public CarbonImmutable $watchedSince,
        public ?CarbonImmutable $changedAt = null,
    ) {}

    public static function of(AlertRule $rule): self
    {
        return new self($rule->trigger, $rule->is_on, $rule->threshold, $rule->watched_since, $rule->changed_at);
    }

    public static function nextHour(CarbonImmutable $time): CarbonImmutable
    {
        return $time->startOfHour()->addHour();
    }

    /**
     * @return CarbonImmutable the first full hour that it judges. In the one that had begun, events may have been counted
     *                         by another threshold
     */
    public function firstHour(): CarbonImmutable
    {
        return self::nextHour($this->watchedSince->max($this->changedAt ?? $this->watchedSince));
    }
}
