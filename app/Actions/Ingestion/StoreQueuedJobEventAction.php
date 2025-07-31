<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\QueuedJobEventDto;
use App\Models\QueuedJobEvent;

final class StoreQueuedJobEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = QueuedJobEventDto::fromArray($data);
        QueuedJobEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
