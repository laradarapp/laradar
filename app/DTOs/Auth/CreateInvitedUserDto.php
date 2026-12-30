<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

use SensitiveParameter;

/**
 * Without an address: that comes from the invitation, never from the form.
 */
final readonly class CreateInvitedUserDto
{
    public function __construct(
        public string $name,
        #[SensitiveParameter] public string $password,
    ) {}
}
