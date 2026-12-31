<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use App\DTOs\Events\OpenExceptionDto;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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
        return [
            ...$this->resource,
            'time' => $this->time('time'),
            // Only an exception can be handled, and has a stack trace.
            ...(array_key_exists('handled', $this->resource) ? ['open' => $this->openId()] : []),
        ];
    }

    /**
     * @return string|null what opens its stack trace, or null if the id of its execution is unusable
     */
    private function openId(): ?string
    {
        return $this->resource['execution'] === null ? null : OpenExceptionDto::idOf(
            $this->resource['execution']['id'],
            (int) Carbon::parse($this->resource['time'], 'UTC')->getPreciseTimestamp(6),
        );
    }
}
