<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use App\DTOs\Events\ExecutionIdDto;
use Generator;
use Illuminate\Http\Request;
use JsonException;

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
            'context' => $this->context(),
            // Null when the id leads nowhere.
            'execution' => ExecutionIdDto::from($this->resource['execution'])?->id,
            'execution_type' => $this->resource['execution_type'],
            'execution_name' => $this->resource['execution_name'],
        ];
    }

    /**
     * @return list<array{key: string, value: string}>|null null when it cannot be read
     */
    private function context(): ?array
    {
        // PHP names the private properties of an object with a leading NUL, and refuses to decode such a name.
        $json = str_replace('"\u0000', '"\u2400', $this->resource['context']);

        try {
            // As objects, or {} would look like []. Long numbers as text, or they would be rounded.
            $context = json_decode($json, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            return null;
        }

        return is_object($context) ? iterator_to_array($this->flatten($context), preserve_keys: false) : null;
    }

    /**
     * Writes nested keys with dots, and every value as text: JavaScript would round a long number.
     *
     * @return Generator<array{key: string, value: string}>
     */
    private function flatten(object|array $values, string $prefix = ''): Generator
    {
        foreach ((array) $values as $key => $value) {
            if ((is_array($value) || is_object($value)) && (array) $value !== []) {
                yield from $this->flatten($value, "{$prefix}{$key}.");
            } else {
                yield ['key' => $this->visible($prefix.$key), 'value' => $this->visible($this->text($value))];
            }
        }
    }

    private function text(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            // Beyond what PHP can hold, such as 1e999. It has no JSON.
            is_float($value) && ! is_finite($value) => (string) $value,
            default => json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
        };
    }

    /**
     * A browser does not show a NUL.
     */
    private function visible(string $text): string
    {
        return str_replace("\0", '␀', $text);
    }
}
