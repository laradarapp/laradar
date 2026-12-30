<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `queued_job` record, version 1, as specified in tests/Formats. It has the group of the job's attempts.
 */
final readonly class QueuedJobEventDto implements EventDto
{
    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public string $jobId,
        public string $class,
        public string $queue,
    ) {}

    public static function table(): string
    {
        return 'queued_job_events';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'queued_job');

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            jobId: $fields->string('job_id'),
            class: $fields->string('class'),
            queue: $fields->string('queue'),
        );
    }

    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'group_hash' => hash('xxh128', "{$this->class}\0{$this->queue}"),
            'timestamp' => RecordFields::toColumn($this->timestamp),
            'trace_id' => $this->traceId,
            'execution_id' => $this->executionId,
            'job_id' => $this->jobId,
            'class' => $this->class,
            'queue' => $this->queue,
        ];
    }
}
