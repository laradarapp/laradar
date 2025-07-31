<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\OutgoingRequestEventDto;
use App\Models\OutgoingRequestEvent;

final class StoreOutgoingRequestEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = OutgoingRequestEventDto::fromArray($data);
        OutgoingRequestEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
