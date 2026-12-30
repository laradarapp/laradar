<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\JsonObject;
use App\Services\Spool\RecordFields;
use JsonException;

/**
 * One `log` record, version 1, as specified in tests/Formats. Lines have no group.
 */
final readonly class LogEventDto implements EventDto
{
    /**
     * @param  string  $context  a JSON object
     */
    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public string $level,
        public string $message,
        public string $context,
        public string $executionType,
        public string $executionName,
    ) {}

    public static function table(): string
    {
        return 'log_events';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'log');

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            level: $fields->string('level'),
            message: $fields->string('message'),
            context: self::text($fields->object('context'), $line),
            executionType: $fields->string('execution_type'),
            executionName: $fields->string('execution_name'),
        );
    }

    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'timestamp' => RecordFields::toColumn($this->timestamp),
            'trace_id' => $this->traceId,
            'execution_id' => $this->executionId,
            'level' => $this->level,
            'message' => $this->message,
            'context' => $this->context,
            'execution_type' => $this->executionType,
            'execution_name' => $this->executionName,
        ];
    }

    /**
     * The context as it was written, because decoding it loses what PHP cannot hold: {} becomes a list, and a number
     * beyond 64 bits is rounded.
     *
     * @param  array<mixed>  $context
     */
    private static function text(array $context, string $line): string
    {
        $text = JsonObject::member($line, 'context');

        // A list, which is how PHP writes an empty array. The column holds objects only.
        return $text[0] === '{' ? $text : self::encode($context);
    }

    /**
     * @param  array<mixed>  $context
     *
     * @throws UnreadableRecordException for a number like 1e999, which PHP reads as infinity and cannot write
     */
    private static function encode(array $context): string
    {
        try {
            return json_encode(
                (object) $context,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
            );
        } catch (JsonException) {
            throw new UnreadableRecordException("The record's context cannot be written as JSON.");
        }
    }
}
