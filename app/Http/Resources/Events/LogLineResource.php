<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Generator;
use Illuminate\Http\Request;

final class LogLineResource extends EventResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'time' => $this->time('time'),
            'level' => $this->resource['level'],
            'message' => $this->resource['message'],
            'context' => iterator_to_array(
                $this->flatten(json_decode($this->resource['context'])),
                preserve_keys: false,
            ),
            'execution_type' => $this->resource['execution_type'],
            'execution_name' => $this->resource['execution_name'],
        ];
    }

    /**
     * Writes nested keys with dots, and every value as text: JavaScript would round a long number.
     *
     * @return Generator<array{key: string, value: string}>
     */
    private function flatten(object|array|null $values, string $prefix = ''): Generator
    {
        foreach ((array) $values as $key => $value) {
            if ((is_array($value) || is_object($value)) && (array) $value !== []) {
                yield from $this->flatten($value, "{$prefix}{$key}.");
            } else {
                yield [
                    'key' => $prefix.$key,
                    'value' => is_string($value) ? $value : json_encode($value, JSON_PRESERVE_ZERO_FRACTION),
                ];
            }
        }
    }
}
