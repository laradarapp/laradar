<?php

declare(strict_types=1);

namespace App\DTOs\Environments;

final readonly class UpdateEnvironmentDto
{
    public function __construct(
        public string $name,
        public string $classification,
    ) {}
}
