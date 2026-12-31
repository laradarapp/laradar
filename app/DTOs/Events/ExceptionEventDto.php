<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `exception` record, version 1, as specified in tests/Formats.
 */
final readonly class ExceptionEventDto implements EventDto
{
    private const int MAX_LINE = 4_294_967_295;

    /**
     * @param  string  $user  the id of the signed-in user, or empty for a guest
     * @param  string  $frames  a JSON list from the throw site outwards, or empty when it is not recorded
     * @param  string  $executionType  empty when it is not recorded what ran the event
     */
    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public string $user,
        public string $class,
        public string $message,
        public string $file,
        public int $line,
        public bool $handled,
        public string $frames,
        public string $executionType,
        public string $executionName,
    ) {}

    public static function table(): string
    {
        return 'exception_events';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'exception');
        [$executionType, $executionName] = $fields->caller();

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            user: $fields->optionalString('user'),
            class: $fields->string('class'),
            message: $fields->string('message'),
            file: $fields->string('file'),
            line: $fields->integer('line', self::MAX_LINE),
            handled: $fields->boolean('handled'),
            frames: $fields->frames(),
            executionType: $executionType,
            executionName: $executionName,
        );
    }

    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'group_hash' => hash('xxh128', "{$this->class}\0{$this->file}\0{$this->line}"),
            'timestamp' => RecordFields::toColumn($this->timestamp),
            'trace_id' => $this->traceId,
            'execution_id' => $this->executionId,
            'user' => $this->user,
            'class' => $this->class,
            'message' => $this->message,
            'file' => $this->file,
            'line' => $this->line,
            'handled' => (int) $this->handled,
            'frames' => $this->frames,
            'execution_type' => $this->executionType,
            'execution_name' => $this->executionName,
        ];
    }
}
