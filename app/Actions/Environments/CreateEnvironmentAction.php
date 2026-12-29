<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use App\DTOs\Environments\CreateEnvironmentDto;
use App\Models\Environment;
use App\Models\Team;
use Illuminate\Support\Str;

final class CreateEnvironmentAction
{
    public function __invoke(Team $team, CreateEnvironmentDto $dto): Environment
    {
        $token = 'ldr_'.Str::random(48);

        return $team->environments()->create([
            'uuid' => (string) Str::uuid(),
            'name' => $dto->name,
            'classification' => $dto->classification,
            'token_hash' => hash('sha256', $token),
            'token' => $token,
        ]);
    }
}
