<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `command` record, version 1, as specified in tests/Formats.
 */
final readonly class CommandEventDto implements EventDto
{
    private const array OUTCOMES = ['successful', 'failed'];

    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public int $duration,
        public string $name,
        public string $outcome,
    ) {}

    public static function table(): string
    {
        return 'command_events';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'command');

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            duration: $fields->integer('duration'),
            name: $fields->string('name'),
            outcome: $fields->choice('outcome', self::OUTCOMES),
        );
    }

    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'group_hash' => hash('xxh128', $this->name),
            'timestamp' => RecordFields::toColumn($this->timestamp),
            'trace_id' => $this->traceId,
            'execution_id' => $this->executionId,
            'duration' => $this->duration,
            'name' => $this->name,
            'outcome' => $this->outcome,
        ];
    }
}
