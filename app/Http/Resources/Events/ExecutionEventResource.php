<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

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
            // Only some kinds have a page for each group.
            'group' => $this->resource['group'] === '' ? null : $this->resource['group'],
        ];
    }
}
