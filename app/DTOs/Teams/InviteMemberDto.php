<?php

declare(strict_types=1);

namespace App\DTOs\Teams;

use App\Enums\TeamRole;

final readonly class InviteMemberDto
{
    public function __construct(public string $email, public TeamRole $role) {}
}
