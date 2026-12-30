<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

final class ExceptionGroupResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['group_hash'],
            'exception' => $this->resource['exception'],
            'message' => $this->resource['message'],
            'location' => $this->resource['location'],
            'is_unhandled' => $this->resource['unhandled'] > 0,
            'total' => $this->resource['total'],
            'users' => $this->resource['users'],
            'last_seen' => $this->time('last_seen'),
        ];
    }
}
