<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\MailEventDto;
use App\Models\MailEvent;

final class StoreMailEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = MailEventDto::fromArray($data);
        MailEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
