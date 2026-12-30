<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

use App\Models\User;

/**
 * Somebody who gave the right password and still owes a two-factor code.
 */
final readonly class PendingLoginDto
{
    public function __construct(
        public User $user,
        /** The invitation they logged in to accept, if any */
        public ?int $invitationId,
    ) {}
}
