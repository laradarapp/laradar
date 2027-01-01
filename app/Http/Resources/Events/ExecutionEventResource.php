<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use App\DTOs\Events\OpenExceptionDto;
use App\DTOs\Events\OpenLineDto;
use Illuminate\Http\Request;

/**
 * One line of the timeline of an execution.
 */
final class ExecutionEventResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'offset' => $this->resource['offset'],
            'kind' => $this->resource['kind'],
            'label' => $this->resource['label'],
            'is_label_cut' => $this->resource['is_label_cut'],
            'detail' => $this->resource['detail'],
            'is_detail_cut' => $this->resource['is_detail_cut'],
            'duration' => $this->resource['duration'],
            // Log lines have no groups.
            'group' => $this->resource['group'] === '' ? null : $this->resource['group'],
            // Of a queued job, unless nobody can know them.
            'attempts' => $this->resource['attempts'],
            'open' => $this->openId(),
        ];
    }

    /**
     * What opens the stack trace of an exception, or the whole of a log line, query or outgoing request.
     */
    private function openId(): ?string
    {
        ['kind' => $kind, 'moment' => $moment] = $this->resource;

        return match (true) {
            $kind === 'exception' => OpenExceptionDto::idOf($this->resource['group'], $moment),
            OpenLineDto::isNamed($kind) => OpenLineDto::idOf($kind, $moment, $this->resource['position']),
            default => null,
        };
    }
}
