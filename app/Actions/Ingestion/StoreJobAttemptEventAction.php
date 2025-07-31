<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\JobAttemptEventDto;
use App\Models\JobAttemptEvent;

final class StoreJobAttemptEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = JobAttemptEventDto::fromArray($data);
        JobAttemptEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
