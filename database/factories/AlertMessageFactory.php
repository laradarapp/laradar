<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AlertMessage;
use App\Models\Environment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertMessage>
 */
final class AlertMessageFactory extends Factory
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
