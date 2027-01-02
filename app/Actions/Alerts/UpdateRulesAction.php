<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\DTOs\Alerts\RuleDto;
use App\DTOs\Alerts\UpdateAlertRulesDto;
use App\Models\AlertFinding;
use App\Models\AlertRule;
use App\Models\Environment;
use Illuminate\Support\Facades\DB;

/**
 * Stores what counts as a problem in an environment. Only what differs is written, because from when a rule holds decides
 * what it finds.
 */
final readonly class UpdateRulesAction
{
    public function __construct(private LockAlertsAction $lock, private FindRulesAction $findRules) {}

    public function __invoke(Environment $environment, UpdateAlertRulesDto $dto): void
    {
        DB::transaction(function () use ($environment, $dto): void {
            $setting = ($this->lock)($environment->id);

            // Somebody has deleted the environment meanwhile.
            if ($setting === null) {
                return;
            }

            $setting->update(['includes_messages' => $dto->includesMessages]);

            foreach (($this->findRules)($environment->id, $setting->created_at) as $rule) {
                ['is_on' => $isOn, 'threshold' => $threshold] = $dto->rules[$rule->trigger->value];

                if ($isOn !== $rule->isOn || $threshold !== $rule->threshold) {
                    $this->store($environment, $rule, $isOn, $threshold);
                }
            }
        });
    }

    private function store(Environment $environment, RuleDto $rule, bool $isOn, int $threshold): void
    {
        $isSwitchedOn = $isOn && ! $rule->isOn;
        $isChanged = $isOn && $rule->isOn;

        AlertRule::query()->upsert([
            'environment_id' => $environment->id,
            'trigger' => $rule->trigger->value,
            'is_on' => $isOn,
            'threshold' => $threshold,
            'watched_since' => $isSwitchedOn ? now() : $rule->watchedSince,
            'changed_at' => match (true) {
                $isSwitchedOn => null,
                $isChanged => now(),
                default => $rule->changedAt,
            },
        ], ['environment_id', 'trigger']);

        if (! $isOn) {
            $findings = AlertFinding::query()->where('environment_id', $environment->id)->where('trigger', $rule->trigger);
            (clone $findings)->whereNull('confirmed_at')->delete();

            if ($rule->trigger->isState()) {
                $findings->whereNull('ended_at')->update(['ended_at' => now()]);
            }
        }
    }
}
