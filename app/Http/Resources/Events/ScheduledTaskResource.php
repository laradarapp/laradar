<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

final class ScheduledTaskResource extends EventResource
{
    /**
     * @return array<string, mixed> `average` is null when no run was timed, and `last_run` when every run was skipped
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['group_hash'],
            'task' => $this->resource['task'],
            'schedule' => $this->resource['schedule'],
            'processed' => $this->resource['processed'],
            'skipped' => $this->resource['skipped'],
            'failed' => $this->resource['failed'],
            'average' => $this->resource['average'],
            'last_run' => $this->time('last_run'),
        ];
    }
}
