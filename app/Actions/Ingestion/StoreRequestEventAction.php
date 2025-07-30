<?php

namespace App\Actions\Ingestion;

use App\Dtos\Events\RequestEventDto;
use App\Models\RequestEvent;

class StoreRequestEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = RequestEventDto::fromArray($data);
        RequestEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
