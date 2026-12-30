<?php

declare(strict_types=1);

namespace App\DTOs\Teams;

use App\Enums\TeamRole;

final readonly class ChangeRoleDto
{
    public function __construct(public TeamRole $role) {}
}
