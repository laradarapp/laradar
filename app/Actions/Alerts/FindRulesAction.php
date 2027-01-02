<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\DTOs\Alerts\RuleDto;
use App\Enums\AlertTrigger;
use App\Models\AlertRule;
use Carbon\CarbonImmutable;

/**
 * The rules of an environment: what somebody has changed, and the defaults for the rest.
 */
final readonly class FindRulesAction
{
    /**
     * @param  CarbonImmutable|null  $since  from when a rule that nobody has changed counts: when the alerts of the environment
     *                                       began, or null if they have not
     * @return array<string, RuleDto> by the value of its trigger, in the order of the triggers
     */
    public function __invoke(int $environmentId, ?CarbonImmutable $since): array
    {
        $changed = AlertRule::query()->where('environment_id', $environmentId)->get()->keyBy(fn (AlertRule $rule): string => $rule->trigger->value);
        $rules = [];

        foreach (AlertTrigger::ofEnvironments() as $trigger) {
            $rule = $changed->get($trigger->value);

            $rules[$trigger->value] = $rule === null
                ? new RuleDto($trigger, true, $trigger->defaultThreshold(), $since ?? CarbonImmutable::now())
                : RuleDto::of($rule);
        }

        return $rules;
    }
}
