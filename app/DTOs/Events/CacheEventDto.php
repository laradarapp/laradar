<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `cache_event` record, version 1, as specified in tests/Formats.
 */
final readonly class CacheEventDto implements EventDto
{
    private const array EVENTS = ['hit', 'miss', 'write', 'delete', 'write_failed', 'delete_failed'];

    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public string $event,
        public string $key,
    ) {}

    public static function table(): string
    {
        return 'cache_events';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'cache_event');
        $event = $fields->string('event');

        if (! in_array($event, self::EVENTS, true)) {
            throw new UnreadableRecordException("The record's event is unknown.");
        }

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            event: $event,
            key: $fields->string('key'),
        );
    }

    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'group_hash' => hash('xxh128', $this->key),
            'timestamp' => RecordFields::toColumn($this->timestamp),
            'trace_id' => $this->traceId,
            'execution_id' => $this->executionId,
            'event' => $this->event,
            'key' => $this->key,
        ];
    }
}
