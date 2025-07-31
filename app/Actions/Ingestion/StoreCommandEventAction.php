<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\CommandEventDto;
use App\Models\CommandEvent;

final class StoreCommandEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = CommandEventDto::fromArray($data);
        CommandEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
