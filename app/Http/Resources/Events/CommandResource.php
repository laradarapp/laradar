<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

final class CommandResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['group_hash'],
            'command' => $this->resource['command'],
            'successful' => $this->resource['successful'],
            'failed' => $this->resource['failed'],
            'total' => $this->resource['total'],
            'average' => $this->resource['average'],
            'p95' => $this->resource['p95'],
        ];
    }
}
