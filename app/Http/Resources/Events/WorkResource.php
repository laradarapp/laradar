<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

/**
 * One statement or host that a route, job, command or task used.
 */
final class WorkResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'group' => $this->resource['group'],
            'label' => $this->resource['label'],
            'is_label_cut' => $this->resource['is_label_cut'],
            // The connection of a query.
            'detail' => $this->resource['detail'],
            'total' => $this->resource['total'],
            'total_time' => $this->resource['total_time'],
            'average' => $this->resource['average'],
        ];
    }
}
