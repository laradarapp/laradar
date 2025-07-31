<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\UserEventDto;
use App\Models\UserEvent;

final class StoreUserEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = UserEventDto::fromArray($data);
        UserEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
