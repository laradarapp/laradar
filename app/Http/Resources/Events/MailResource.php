<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Request;

final class MailResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['group_hash'],
            'mailable' => $this->resource['mailable'],
            'sent' => $this->resource['sent'],
            'average' => $this->resource['average'],
            'p95' => $this->resource['p95'],
            'last_sent' => $this->time('last_sent'),
        ];
    }
}
