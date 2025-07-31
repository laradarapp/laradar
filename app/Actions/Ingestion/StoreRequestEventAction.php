<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\RequestEventDto;
use App\Models\RequestEvent;

final class StoreRequestEventAction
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
