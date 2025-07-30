<?php

namespace App\Actions\Ingestion;

use App\Dtos\Events\LogEventDto;
use App\Models\LogEvent;

class StoreLogEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = LogEventDto::fromArray($data);
        LogEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
