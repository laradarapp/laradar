<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Environment;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Environment>
 */
final class EnvironmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $token = 'ldr_'.Str::random(48);

        return [
            'uuid' => (string) Str::uuid(),
            'team_id' => Team::factory(),
            'name' => fake()->word(),
            'classification' => 'Production',
            'token_hash' => hash('sha256', $token),
            'token' => $token,
        ];
    }
}
