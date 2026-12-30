<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

final class QueryResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['group_hash'],
            'query' => $this->resource['query'],
            'connection' => $this->resource['connection'],
            'total' => $this->resource['total'],
            'total_time' => $this->resource['total_time'],
            'average' => $this->resource['average'],
            'p95' => $this->resource['p95'],
        ];
    }
}
