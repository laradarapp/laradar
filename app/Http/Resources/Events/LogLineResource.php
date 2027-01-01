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
     * How much of a context is shown. Nested keys are written out for every value, so without an end 200 KB of context
     * could become gigabytes of text.
     */
    private const int MAX_ENTRIES = 1_000;

    private const int MAX_BYTES = 65_536;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isCut = false;
        $context = $this->context($isCut);

        return [
            'time' => $this->time('time'),
            'level' => $this->resource['level'],
            'message' => $this->resource['message'],
            'context' => $context,
            'context_is_cut' => $isCut,
            // Null when the id leads nowhere.
            'execution' => ExecutionIdDto::from($this->resource['execution'])?->id,
            'execution_type' => $this->resource['execution_type'],
            'execution_name' => $this->resource['execution_name'],
        ];
    }

    /**
     * @return list<array{key: string, value: string}>|null null when it cannot be read
     */
    private function context(bool &$isCut): ?array
    {
        // PHP names the private properties of an object with a leading NUL, and refuses to decode such a name.
        $json = str_replace('"\u0000', '"\u2400', $this->resource['context']);

        try {
            // As objects, or {} would look like []. Long numbers as text, or they would be rounded.
            $context = json_decode($json, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            return null;
        }

        if (! is_object($context)) {
            return null;
        }

        $entries = [];
        $bytesLeft = self::MAX_BYTES;

        foreach ($this->flatten($context) as [$key, $value]) {
            if (count($entries) === self::MAX_ENTRIES || $bytesLeft === 0) {
                $isCut = true;

                break;
            }

            $shownKey = mb_strcut($key, 0, $bytesLeft);
            $shownValue = mb_strcut($value, 0, $bytesLeft - strlen($shownKey));
            $entries[] = ['key' => $shownKey, 'value' => $shownValue];

            if ($shownKey !== $key || $shownValue !== $value) {
                $isCut = true;

                break;
            }

            $bytesLeft -= strlen($key) + strlen($value);
        }

        return $entries;
    }

    /**
     * Writes nested keys with dots, and every value as text: JavaScript would round a long number.
     *
     * @return Generator<array{string, string}> the key and the value
     */
    private function flatten(object|array $values, string $prefix = ''): Generator
    {
        foreach ((array) $values as $key => $value) {
            if ((is_array($value) || is_object($value)) && (array) $value !== []) {
                // No longer than what is shown, or every level would hold another copy of a long key. A character has at
                // most 4 bytes, so a prefix that is cut here is too long in any case.
                yield from $this->flatten($value, mb_strcut("{$prefix}{$key}.", 0, self::MAX_BYTES + 4));
            } else {
                yield [$this->visible($prefix.$key), $this->visible($this->text($value))];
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
