<?php

declare(strict_types=1);

namespace App\DTOs\Teams;

final readonly class CreateTeamDto
{
    public function __construct(public string $name) {}
}
