<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `request` record, version 1, as specified in tests/Formats.
 */
final readonly class RequestEventDto implements EventDto
{
    private const int MAX_STATUS = 65_535;

    /**
     * @param  string  $user  the id of the signed-in user, or empty for a guest
     * @param  string  $server  empty when it is not recorded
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
        public string $server,
    ) {}

    public static function table(): string
    {
        return 'request_events';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'request');
        $user = $record['user'] ?? null;

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            // Never refused: the first release stored such a record, and may have begun a drain batch that holds one.
            user: is_string($user) || is_int($user) || is_float($user) ? (string) $user : '',
            duration: $fields->integer('duration'),
            method: $fields->string('method'),
            domain: $fields->string('domain'),
            path: $fields->string('path'),
            status: $fields->integer('status', self::MAX_STATUS),
            server: $fields->lenientText('server', RecordFields::MAX_SERVER_BYTES),
        );
    }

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
            'server' => $this->server,
        ];
    }
}
