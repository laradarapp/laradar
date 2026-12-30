<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

final class JobResource extends EventResource
{
    /**
     * @return array<string, mixed> `average` and `p95` are null for a job that was queued and never tried
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['group_hash'],
            'job' => $this->resource['job'],
            'queue' => $this->resource['queue'],
            'queued' => $this->resource['queued'],
            'processed' => $this->resource['processed'],
            'released' => $this->resource['released'],
            'failed' => $this->resource['failed'],
            'total' => $this->resource['total'],
            'average' => $this->resource['average'],
            'p95' => $this->resource['p95'],
        ];
    }
}
