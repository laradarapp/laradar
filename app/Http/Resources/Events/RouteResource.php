<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

final class RouteResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['group_hash'],
            'method' => $this->resource['method'],
            'route' => $this->resource['route'],
            'success' => $this->resource['success'],
            'client_errors' => $this->resource['client_errors'],
            'server_errors' => $this->resource['server_errors'],
            'total' => $this->resource['total'],
            'average' => $this->resource['average'],
            'p95' => $this->resource['p95'],
        ];
    }
}
