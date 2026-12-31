<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

/**
 * One event of a group. Its definition states the columns.
 */
final class GroupEventResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [...$this->resource, 'time' => $this->time('time')];
    }
}
