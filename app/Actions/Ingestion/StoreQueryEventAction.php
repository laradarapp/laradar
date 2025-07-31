<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Dtos\Events\QueryEventDto;
use App\Models\QueryEvent;

final class StoreQueryEventAction
{
    public function handle(int $environmentId, array $data): void
    {
        $dto = QueryEventDto::fromArray($data);
        QueryEvent::create([
            ...$dto->toArray(),
            'environment_id' => $environmentId,
        ]);
    }
}
