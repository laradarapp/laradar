<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `query` record, version 1, as specified in tests/Formats.
 */
final readonly class QueryEventDto implements EventDto
{
    // A list after IN: placeholders, numbers and quoted text. Also one that the beacon cut off at its length limit. A
    // sub-select does not match.
    private const string IN_LIST = <<<'REGEX'
        /\bin\s*\(\s*+(?:\?|[:$]\w++|-?\d++(?:\.\d++)?+|'(?:[^']|'')*+')(?:\s*+,\s*+(?:\?|[:$]\w++|-?\d++(?:\.\d++)?+|'(?:[^']|'')*+'))*+\s*+,?+\s*+(?:\)|$)/iu
        REGEX;

    /**
     * @param  string  $executionType  empty when it is not recorded what ran the event
     */
    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $traceId,
        public string $executionId,
        public int $duration,
        public string $sql,
        public string $connection,
        public string $executionType,
        public string $executionName,
    ) {}

    public static function table(): string
    {
        return 'query_events';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'query');
        [$executionType, $executionName] = $fields->caller();

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            traceId: $fields->string('trace_id'),
            executionId: $fields->string('execution_id'),
            duration: $fields->integer('duration'),
            sql: self::normalise($fields->string('sql')),
            connection: $fields->string('connection'),
            executionType: $executionType,
            executionName: $executionName,
        );
    }

    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'group_hash' => hash('xxh128', "{$this->sql}\0{$this->connection}"),
            'timestamp' => RecordFields::toColumn($this->timestamp),
            'trace_id' => $this->traceId,
            'execution_id' => $this->executionId,
            'duration' => $this->duration,
            'sql' => $this->sql,
            'connection' => $this->connection,
            'execution_type' => $this->executionType,
            'execution_name' => $this->executionName,
        ];
    }

    /**
     * Makes queries that differ only in their layout or in the length of a list one group. Without the u flag, \s
     * matches one byte of some letters in certain locales, and what is left is not text any more.
     */
    private static function normalise(string $sql): string
    {
        return preg_replace(['/\s+/u', self::IN_LIST], [' ', 'in (?)'], $sql) ?? $sql;
    }
}
