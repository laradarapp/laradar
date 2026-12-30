<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

use SensitiveParameter;

/**
 * A code from the authenticator app, or a recovery code in its place.
 */
final readonly class TwoFactorDto
{
    public function __construct(
        #[SensitiveParameter] public string $code,
        public bool $isRecoveryCode,
    ) {}
}
