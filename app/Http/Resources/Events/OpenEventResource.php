<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

/**
 * One query or outgoing request that is open in a timeline. Its group is that of the line.
 */
final class OpenEventResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...array_diff_key($this->resource, ['group' => 0]),
            // Without a type it is not recorded.
            'execution_type' => $this->resource['execution_type'] === '' ? null : $this->resource['execution_type'],
        ];
    }
}
