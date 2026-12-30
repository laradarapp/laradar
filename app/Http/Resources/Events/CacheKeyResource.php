<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

final class CacheKeyResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['group_hash'],
            'key' => $this->resource['key'],
            'hits' => $this->resource['hits'],
            'misses' => $this->resource['misses'],
            'hit_rate' => $this->resource['hit_rate'],
            'writes' => $this->resource['writes'],
            'deletes' => $this->resource['deletes'],
            'failures' => $this->resource['failures'],
        ];
    }
}
