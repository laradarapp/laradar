<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

final class ActiveUserResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            // The hash in the address of the user's page, which also names the open row.
            'group' => $this->resource['group_hash'],
            'id' => $this->resource['id'],
            'name' => $this->resource['name'],
            'username' => $this->resource['username'],
            'total' => $this->resource['total'],
            'exceptions' => $this->resource['exceptions'],
            'last_seen' => $this->time('last_seen'),
        ];
    }
}
