<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

final class NotificationResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['group_hash'],
            'notification' => $this->resource['notification'],
            'channel' => $this->resource['channel'],
            'sent' => $this->resource['sent'],
            'average' => $this->resource['average'],
            'p95' => $this->resource['p95'],
            'last_sent' => $this->time('last_sent'),
        ];
    }
}
