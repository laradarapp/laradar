<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AlertTrigger;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use App\Models\Environment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AlertFinding>
 */
final class AlertFindingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'environment_id' => Environment::factory(),
            'trigger' => AlertTrigger::NewException,
            'subject' => md5(Str::random()),
            'hour' => now()->startOfHour(),
            'covers_until' => fn (array $attributes) => $attributes['hour'],
            'data' => ['label' => 'App\\Exceptions\\OutOfStock', 'place' => 'app/Cart.php:12', 'count' => 3, 'group' => str_repeat('a', 32)],
            'suspected_at' => now()->subMinute(),
            'confirmed_at' => now(),
        ];
    }

    /**
     * Seen by one round only.
     */
    public function suspected(): self
    {
        return $this->state(['confirmed_at' => null]);
    }

    /**
     * Put into a message, or not told because nobody was there to tell.
     */
    public function settled(?AlertMessage $message = null): self
    {
        return $this->state(['settled_at' => now(), 'message_id' => $message?->id]);
    }
}
