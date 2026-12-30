<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

final readonly class UpdateProfileDto
{
    public function __construct(
        public string $name,
        public string $email,
    ) {}
}
