<?php

declare(strict_types=1);

namespace App\Services\Spool;

use App\DTOs\Events\CacheEventDto;
use App\DTOs\Events\CommandEventDto;
use App\DTOs\Events\EventDto;
use App\DTOs\Events\ExceptionEventDto;
use App\DTOs\Events\JobAttemptEventDto;
use App\DTOs\Events\LogEventDto;
use App\DTOs\Events\MailEventDto;
use App\DTOs\Events\NotificationEventDto;
use App\DTOs\Events\OutgoingRequestEventDto;
use App\DTOs\Events\QueryEventDto;
use App\DTOs\Events\QueuedJobEventDto;
use App\DTOs\Events\RequestEventDto;
use App\DTOs\Events\ScheduledTaskEventDto;
use App\DTOs\Events\UnreadableRecordException;
use App\DTOs\Events\UserDetailsDto;

/**
 * Turns one line of a batch into an event, or says why it cannot be stored. What it decides depends on nothing
 * but its arguments, because a retry must send the same rows.
 */
final readonly class RecordDecoder
{
    /**
     * Every type of record that can be stored.
     *
     * @var array<string, class-string<EventDto>>
     */
    private const array EVENTS = [
        'request' => RequestEventDto::class,
        'query' => QueryEventDto::class,
        'outgoing_request' => OutgoingRequestEventDto::class,
        'exception' => ExceptionEventDto::class,
        'cache_event' => CacheEventDto::class,
        'log' => LogEventDto::class,
        'user' => UserDetailsDto::class,
        'queued_job' => QueuedJobEventDto::class,
        'job_attempt' => JobAttemptEventDto::class,
        'command' => CommandEventDto::class,
        'scheduled_task' => ScheduledTaskEventDto::class,
        'mail' => MailEventDto::class,
        'notification' => NotificationEventDto::class,
    ];

    private const int MAX_LINE_BYTES = 256 * 1024;

    private const int DAY = 86_400 * 1_000_000;

    // The longest retention. ClickHouse deletes what lies between the configured one and this.
    private const int MAX_AGE = 90 * self::DAY;

    /**
     * @param  int  $sealedAt  when the drain batch was sealed, in microseconds since the epoch. Never the
     *                         current time, or a retry could choose other rows under the same token
     * @param  string|null  $table  to read only the records of one table
     * @return EventDto|null null for an event past the longest retention, or of another table
     *
     * @throws UnreadableRecordException
     */
    public function decode(string $line, string $environmentUuid, int $sealedAt, ?string $table = null): ?EventDto
    {
        if (strlen($line) > self::MAX_LINE_BYTES) {
            throw new UnreadableRecordException('The line is over 256 KB.');
        }

        $record = json_decode($line, associative: true);

        if (! is_array($record)) {
            throw new UnreadableRecordException('The line is not a JSON object.');
        }

        $type = $record['type'] ?? null;
        $class = is_string($type) ? self::EVENTS[$type] ?? null : null;

        if ($class === null) {
            throw RecordFields::unknown();
        }

        if ($table !== null && $class::table() !== $table) {
            return null;
        }

        // First, because a timestamp only has this meaning in a version we know.
        $event = $class::fromRecord($environmentUuid, $record, $line);

        // The time as it was sent. The event holds it limited to its column.
        $timestamp = RecordFields::number($record, 'timestamp');

        // One bad clock could otherwise create many stray partitions.
        if ($timestamp > $sealedAt + self::DAY) {
            throw new UnreadableRecordException('The record is dated more than a day ahead.');
        }

        return $timestamp < $sealedAt - self::MAX_AGE ? null : $event;
    }
}
