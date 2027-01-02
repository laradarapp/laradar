<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AlertSetting;
use App\Models\Environment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertSetting>
 */
final class AlertSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'environment_id' => Environment::factory(),
            'created_at' => now(),
        ];
    }
}
