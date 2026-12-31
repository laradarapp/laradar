<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use App\DTOs\Events\OpenExceptionDto;
use Illuminate\Http\Request;

/**
 * One line of the timeline of an execution.
 */
final class ExecutionEventResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'offset' => $this->resource['offset'],
            'kind' => $this->resource['kind'],
            'label' => $this->resource['label'],
            'detail' => $this->resource['detail'],
            'duration' => $this->resource['duration'],
            // Log lines have no groups.
            'group' => $this->resource['group'] === '' ? null : $this->resource['group'],
            // Of a queued job, unless nobody can know them.
            'attempts' => $this->resource['attempts'],
            // What opens the stack trace of an exception.
            'open' => $this->resource['moment'] === null ? null : OpenExceptionDto::idOf($this->resource['group'], $this->resource['moment']),
        ];
    }
}
