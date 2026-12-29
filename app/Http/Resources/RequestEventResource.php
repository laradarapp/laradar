<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of request_events, as ClickHouse returns it.
 *
 * @property array<string, mixed> $resource
 */
final class RequestEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'execution_id' => $this->resource['execution_id'],
            // ClickHouse writes "2026-12-29 10:15:00.123456" and the column is in UTC.
            'time' => str_replace(' ', 'T', $this->resource['timestamp']).'Z',
            'method' => $this->resource['method'],
            'path' => $this->resource['path'],
            'status' => (int) $this->resource['status'],
            'duration' => (int) $this->resource['duration'],
        ];
    }
}
