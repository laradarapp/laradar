<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AlertDelivery;
use App\Models\AlertMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertDelivery>
 */
final class AlertDeliveryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'message_id' => AlertMessage::factory(),
            'channel' => AlertDelivery::MAIL,
            'user_id' => User::factory(),
            'next_attempt_at' => now(),
        ];
    }
}
