<?php

namespace App\Actions\Ingestion;


use App\Dtos\Events\ExceptionEventDto;
use App\Models\ExceptionEvent;

class StoreExceptionEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = ExceptionEventDto::fromArray($data);
        ExceptionEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
