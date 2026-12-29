<?php

declare(strict_types=1);

namespace App\Services\Spool;

use App\DTOs\Events\RequestEventDto;
use App\DTOs\Events\UnreadableRecordException;

/**
 * Turns one line of a batch into an event, or says why it cannot be stored. What it decides depends on nothing
 * but its arguments, because a retry must send the same rows.
 */
final readonly class RecordDecoder
{
    private const int MAX_LINE_BYTES = 256 * 1024;

    private const int DAY = 86_400 * 1_000_000;

    // The longest retention. ClickHouse deletes what lies between the configured one and this.
    private const int MAX_AGE = 90 * self::DAY;

    /**
     * @param  int  $sealedAt  when the drain batch was sealed, in microseconds since the epoch. Never the
     *                         current time, or a retry could choose other rows under the same token
     * @return RequestEventDto|null null for an event past the longest retention
     *
     * @throws UnreadableRecordException
     */
    public function decode(string $line, string $environmentUuid, int $sealedAt): ?RequestEventDto
    {
        if (strlen($line) > self::MAX_LINE_BYTES) {
            throw new UnreadableRecordException('The line is over 256 KB.');
        }

        $record = json_decode($line, associative: true);

        if (! is_array($record)) {
            throw new UnreadableRecordException('The line is not a JSON object.');
        }

        // First, because a timestamp only has this meaning in a version we know.
        $event = RequestEventDto::fromRecord($environmentUuid, $record);

        // The time as it was sent. The event holds it limited to its column.
        $timestamp = RequestEventDto::number($record, 'timestamp');

        // One bad clock could otherwise create many stray partitions.
        if ($timestamp > $sealedAt + self::DAY) {
            throw new UnreadableRecordException('The record is dated more than a day ahead.');
        }

        return $timestamp < $sealedAt - self::MAX_AGE ? null : $event;
    }
}
