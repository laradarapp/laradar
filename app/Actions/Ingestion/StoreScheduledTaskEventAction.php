<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\ScheduledTaskEventDto;
use App\Models\ScheduledTaskEvent;

final class StoreScheduledTaskEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = ScheduledTaskEventDto::fromArray($data);
        ScheduledTaskEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
