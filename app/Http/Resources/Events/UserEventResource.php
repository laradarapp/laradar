<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use App\DTOs\Events\ExecutionIdDto;
use Illuminate\Http\Request;

/**
 * One request or exception of a user. Both are described by the same columns.
 */
final class UserEventResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $execution = $this->resource['execution'];

        return [
            'time' => $this->time('time'),
            'label' => $this->resource['label'],
            'message' => $this->resource['message'],
            // The status of a request, or whether an exception was handled.
            'outcome' => $this->resource['outcome'],
            'duration' => $this->resource['duration'],
            // Its page, unless the id leads nowhere.
            'execution' => ExecutionIdDto::from($execution) === null ? null : ['id' => $execution],
        ];
    }
}
