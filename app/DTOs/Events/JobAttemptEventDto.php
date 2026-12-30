<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `job_attempt` record, version 1, as specified in tests/Formats. It has the group of the queued job.
 */
final readonly class JobAttemptEventDto implements EventDto
{
    private const array OUTCOMES = ['processed', 'released', 'failed'];

    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public int $duration,
        public string $jobId,
        public string $class,
        public string $queue,
        public string $outcome,
    ) {}

    public static function table(): string
    {
        return 'job_attempt_events';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'job_attempt');

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            duration: $fields->integer('duration'),
            jobId: $fields->string('job_id'),
            class: $fields->string('class'),
            queue: $fields->string('queue'),
            outcome: $fields->choice('outcome', self::OUTCOMES),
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
            'duration' => $this->duration,
            'job_id' => $this->jobId,
            'class' => $this->class,
            'queue' => $this->queue,
            'outcome' => $this->outcome,
        ];
    }
}
