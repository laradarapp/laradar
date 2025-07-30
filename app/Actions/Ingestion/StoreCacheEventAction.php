<?php

namespace App\Actions\Ingestion;

use App\Dtos\Events\CacheEventDto;
use App\Models\CacheEvent;

class StoreCacheEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = CacheEventDto::fromArray($data);
        CacheEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
