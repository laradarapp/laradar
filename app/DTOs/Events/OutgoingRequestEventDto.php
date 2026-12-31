<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `outgoing_request` record, version 1, as specified in tests/Formats.
 */
final readonly class OutgoingRequestEventDto implements EventDto
{
    private const int MAX_STATUS = 65_535;

    /**
     * @param  int  $status  0 when there was no response
     * @param  string  $executionType  empty when it is not recorded what ran the event
     */
    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public int $duration,
        public string $host,
        public int $status,
        public string $executionType,
        public string $executionName,
    ) {}

    public static function table(): string
    {
        return 'outgoing_request_events';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'outgoing_request');
        [$executionType, $executionName] = $fields->caller();

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            duration: $fields->integer('duration'),
            host: $fields->string('host'),
            status: $fields->integer('status', self::MAX_STATUS),
            executionType: $executionType,
            executionName: $executionName,
        );
    }

    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'group_hash' => hash('xxh128', $this->host),
            'timestamp' => RecordFields::toColumn($this->timestamp),
            'trace_id' => $this->traceId,
            'execution_id' => $this->executionId,
            'duration' => $this->duration,
            'host' => $this->host,
            'status' => $this->status,
            'execution_type' => $this->executionType,
            'execution_name' => $this->executionName,
        ];
    }
}
