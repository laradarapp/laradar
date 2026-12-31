<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `scheduled_task` record, version 1, as specified in tests/Formats.
 *
 * A run in the background and a skipped one have no duration.
 */
final readonly class ScheduledTaskEventDto implements EventDto
{
    private const array OUTCOMES = ['processed', 'failed', 'skipped'];

    /**
     * @param  string  $server  empty when it is not recorded
     */
    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public ?int $duration,
        public string $name,
        public string $expression,
        public string $outcome,
        public string $server,
    ) {}

    public static function table(): string
    {
        return 'scheduled_task_events';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'scheduled_task');

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            duration: $fields->optionalInteger('duration'),
            name: $fields->string('name'),
            expression: $fields->string('expression'),
            outcome: $fields->choice('outcome', self::OUTCOMES),
            server: $fields->lenientText('server', RecordFields::MAX_SERVER_BYTES),
        );
    }

    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'group_hash' => hash('xxh128', "{$this->name}\0{$this->expression}"),
            'timestamp' => RecordFields::toColumn($this->timestamp),
            'trace_id' => $this->traceId,
            'execution_id' => $this->executionId,
            'duration' => $this->duration ?? 0,
            // A duration of 0 can also be measured.
            'is_timed' => (int) ($this->duration !== null),
            'name' => $this->name,
            'expression' => $this->expression,
            'outcome' => $this->outcome,
            'server' => $this->server,
        ];
    }
}
