<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Contracts\Encryption\DecryptException;

/**
 * For a model that keeps an encrypted copy of a token to show it again.
 */
trait ReadsToken
{
    /**
     * Null when it was encrypted with an APP_KEY that is lost. The token itself still works, by its hash.
     */
    public function readableToken(): ?string
    {
        try {
            return $this->getAttribute('token');
        } catch (DecryptException) {
            return null;
        }
    }
}
