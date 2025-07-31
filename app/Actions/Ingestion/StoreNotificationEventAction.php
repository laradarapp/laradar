<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\NotificationEventDto;
use App\Models\NotificationEvent;

final class StoreNotificationEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = NotificationEventDto::fromArray($data);
        NotificationEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
