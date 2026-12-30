<?php

declare(strict_types=1);

namespace App\DTOs\Events;

use App\Services\Spool\RecordFields;

/**
 * One `user` record, version 1, as specified in tests/Formats. It names a user at the end of an execution.
 */
final readonly class UserDetailsDto implements EventDto
{
    public function __construct(
        public string $environmentUuid,
        public int $timestamp,
        public string $userId,
        public string $name,
        public string $username,
    ) {}

    public static function table(): string
    {
        return 'user_details';
    }

    public static function fromRecord(string $environmentUuid, array $record, string $line): self
    {
        $fields = RecordFields::of($record, 'user');
        $userId = $fields->string('id');

        if ($userId === '') {
            throw new UnreadableRecordException("The record's id is empty.");
        }

        return new self(
            environmentUuid: $environmentUuid,
            timestamp: $fields->timestamp(),
            userId: $userId,
            name: $fields->string('name'),
            username: $fields->string('username'),
        );
    }

    public function toRow(): array
    {
        return [
            'environment_uuid' => $this->environmentUuid,
            'user_id' => $this->userId,
            'name' => $this->name,
            'username' => $this->username,
            // Part of the sorting key, so that this row does not replace one that knew more. 0 is a complete row.
            'missing' => ($this->name === '' ? 1 : 0) + ($this->username === '' ? 2 : 0),
            'timestamp' => RecordFields::toColumn($this->timestamp),
        ];
    }
}
