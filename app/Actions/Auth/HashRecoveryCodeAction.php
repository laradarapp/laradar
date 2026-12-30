<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Recovery codes are random enough for a plain hash. Case, spaces and hyphens are only for reading.
 */
final class HashRecoveryCodeAction
{
    public function __invoke(#[SensitiveParameter] string $code): string
    {
        return hash('sha256', Str::lower((string) preg_replace('/[\s-]+/', '', $code)));
    }
}
