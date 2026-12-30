<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

use SensitiveParameter;

/**
 * What an authenticator app needs once.
 */
final readonly class TwoFactorSetupDto
{
    public function __construct(
        #[SensitiveParameter] public string $secret,
        /** SVG markup of the secret */
        #[SensitiveParameter] public string $qrCode,
    ) {}
}
