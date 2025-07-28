<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Environment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Str;

/**
 * @extends Factory<Environment>
 */
final class EnvironmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'classification' => fake()->randomElement(['dev', 'test', 'sit', 'prod']),
            'base_url' => fake()->url(),
            'token' => Str::random(64),
        ];
    }
}
