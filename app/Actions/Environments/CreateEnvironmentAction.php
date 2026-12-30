<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use App\DTOs\Environments\CreateEnvironmentDto;
use App\Models\Environment;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class CreateEnvironmentAction
{
    public function __construct(private GenerateTokenAction $generateToken) {}

    public function __invoke(Team $team, CreateEnvironmentDto $dto): Environment
    {
        $token = ($this->generateToken)();

        return DB::transaction(function () use ($team, $dto, $token): Environment {
            // The team may be about to be deleted. Without waiting for that, the foreign key would refuse this one.
            $team = Team::query()->lockForUpdate()->findOrFail($team->id);

            return $team->environments()->create([
                'uuid' => (string) Str::uuid(),
                'name' => $dto->name,
                'classification' => $dto->classification,
                'token_hash' => hash('sha256', $token),
                'token' => $token,
            ]);
        });
    }
}
