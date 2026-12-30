<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `request` record, version 1, as specified in tests/Formats.
 */
final readonly class RequestEventDto
{
    private const int MAX_STATUS = 65_535;

    /**
     * @param  string  $user  the id of the signed-in user, or empty for a guest
     */
    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public string $user,
        public int $duration,
        public string $method,
        public string $domain,
        public string $path,
        public int $status,
    ) {}

    /**
     * The environment comes from the ingest token through the file name. Nothing in the record can change it.
     *
     * @param  array<mixed>  $record
     *
     * @throws UnreadableRecordException
     */
    public static function fromRecord(string $environmentUuid, array $record): self
    {
        $fields = RecordFields::of($record, 'request');

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            user: $fields->optionalString('user'),
            duration: $fields->integer('duration'),
            method: $fields->string('method'),
            domain: $fields->string('domain'),
            path: $fields->string('path'),
            status: $fields->integer('status', self::MAX_STATUS),
        );
    }

    /**
     * @return array<string, int|string> the values by column of request_events
     */
    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'group_hash' => hash('xxh128', "{$this->method}\0{$this->domain}\0{$this->path}"),
            'timestamp' => RecordFields::toColumn($this->timestamp),
            'trace_id' => $this->traceId,
            'execution_id' => $this->executionId,
            'user' => $this->user,
            'duration' => $this->duration,
            'method' => $this->method,
            'domain' => $this->domain,
            'path' => $this->path,
            'status' => $this->status,
        ];
    }
}
