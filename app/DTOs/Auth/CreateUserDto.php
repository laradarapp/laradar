<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

use SensitiveParameter;

final readonly class CreateUserDto
{
    public function __construct(
        public string $name,
        public string $email,
        public string $teamName,
        #[SensitiveParameter] public string $password,
    ) {}
}
