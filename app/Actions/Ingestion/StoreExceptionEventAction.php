<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\ExceptionEventDto;
use App\Models\ExceptionEvent;

final class StoreExceptionEventAction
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
