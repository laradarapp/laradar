<?php

namespace App\Actions\Ingestion;

use App\Dtos\Events\QueryEventDto;
use App\Models\QueryEvent;

class StoreQueryEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = QueryEventDto::fromArray($data);
        QueryEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
