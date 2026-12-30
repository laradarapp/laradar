<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

use SensitiveParameter;

final readonly class ChangePasswordDto
{
    public function __construct(#[SensitiveParameter] public string $password) {}
}
