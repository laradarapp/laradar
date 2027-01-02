<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AlertTrigger;
use App\Models\AlertRule;
use App\Models\Environment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertRule>
 */
final class AlertRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'environment_id' => Environment::factory(),
            'trigger' => AlertTrigger::NewException,
            'is_on' => true,
            'threshold' => 1,
            'watched_since' => now(),
        ];
    }
}
