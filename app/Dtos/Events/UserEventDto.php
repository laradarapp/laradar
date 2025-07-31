<?php

declare(strict_types=1);

namespace App\Dtos\Events;

use App\Concerns\Arrayable;

final class UserEventDto
{
    use Arrayable;

    public function __construct(
        public float $timestamp,
        public string $identifier,
        public string $user_id,
        public string $name,
        public string $username,
    ) {}

    public static function fromArray(array $input): self
    {
        return new self(
            timestamp: (float) $input['timestamp'],
            identifier: md5((string) $input['id']),
            user_id: $input['id'],
            name: $input['name'],
            username: $input['username'],
        );
    }
}
