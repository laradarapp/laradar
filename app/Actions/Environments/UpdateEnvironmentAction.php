<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use App\DTOs\Environments\UpdateEnvironmentDto;
use App\Models\Environment;

final class UpdateEnvironmentAction
{
    public function __invoke(Environment $environment, UpdateEnvironmentDto $dto): void
    {
        $environment->update([
            'name' => $dto->name,
            'classification' => $dto->classification,
        ]);
    }
}
