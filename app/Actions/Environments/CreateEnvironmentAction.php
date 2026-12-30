<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use App\DTOs\Environments\CreateEnvironmentDto;
use App\Models\Environment;
use App\Models\Team;
use Illuminate\Support\Str;

final readonly class CreateEnvironmentAction
{
    public function __construct(private GenerateTokenAction $generateToken) {}

    public function __invoke(Team $team, CreateEnvironmentDto $dto): Environment
    {
        $token = ($this->generateToken)();

        return $team->environments()->create([
            'uuid' => (string) Str::uuid(),
            'name' => $dto->name,
            'classification' => $dto->classification,
            'token_hash' => hash('sha256', $token),
            'token' => $token,
        ]);
    }
}
