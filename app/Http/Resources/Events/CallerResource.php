<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

/**
 * One route, job, command or task that ran events of a group, or all of those events that do not say what ran them.
 */
final class CallerResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            // Without a type it is not recorded. A request without a route has a type and an empty name.
            'type' => $this->resource['type'] === '' ? null : $this->resource['type'],
            'name' => $this->resource['name'],
            'group' => $this->resource['group'],
            'total' => $this->resource['total'],
            'total_time' => $this->resource['total_time'],
            'average' => $this->resource['average'],
        ];
    }
}
