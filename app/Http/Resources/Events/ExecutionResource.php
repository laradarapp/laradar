<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

/**
 * What an execution was. Only the id is there when it has no record of its own.
 */
final class ExecutionResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'type' => $this->resource['type'] ?? null,
            'name' => $this->resource['name'] ?? null,
            'group' => $this->resource['group'] ?? null,
            'result' => $this->resource['result'] ?? null,
            // In microseconds since the epoch, which a time in JavaScript would round.
            'moment' => $this->resource['moment'] ?? null,
            'duration' => $this->resource['duration'] ?? null,
            'user' => ($this->resource['user'] ?? '') === '' ? null : $this->resource['user'],
            'queue' => $this->resource['queue'] ?? null,
            'job_id' => $this->resource['job_id'] ?? null,
            'expression' => $this->resource['expression'] ?? null,
            // Of a job attempt: the id, type and name of what queued it, if that is known.
            'queued_by' => $this->resource['queued_by'] ?? null,
        ];
    }
}
