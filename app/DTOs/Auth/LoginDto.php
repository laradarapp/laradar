<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

use SensitiveParameter;

final readonly class LoginDto
{
    public function __construct(
        public string $email,
        #[SensitiveParameter] public string $password,
        public string $ipAddress,
    ) {}
}
