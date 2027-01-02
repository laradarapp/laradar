<?php

declare(strict_types=1);

namespace App\DTOs\Alerts;

use App\Models\AlertFinding;
use Carbon\CarbonImmutable;

/**
 * Something that one look has found, before it is known whether a second one finds it too. Every text of an event passes
 * through here on its way to PostgreSQL.
 */
final readonly class CandidateDto
{
    /** More than these together are one finding. */
    public const int MOST_LISTED = 20;

    public const int MOST_NAMED = 5;

    private const int LONGEST_TEXT = 500;

    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(
        public string $subject,
        public CarbonImmutable $hour,
        public array $data,
    ) {}

    /**
     * @param  int  $hour  its start, in seconds since the epoch
     * @param  array<string, mixed>  $data  what a message and the page show
     */
    public static function of(string $subject, int $hour, array $data): self
    {
        return new self($subject, CarbonImmutable::createFromTimestampUTC($hour), self::storable($data));
    }

    /**
     * Makes candidates of the groups that a read returned, or a single one if they are too many.
     *
     * @param  list<array{subject: string, hour: int, label: string, place: string, count: int, group: string}>  $rows  the newest first
     * @param  callable(): array{number: int, top: list<array{label: string, place: string, count: int}>}  $countAll  asked
     *                                                                                                                only if there are more than these rows
     * @return list<self>
     */
    public static function fromGroups(array $rows, KnownSubjectsDto $known, callable $countAll): array
    {
        $left = array_values(array_filter($rows, fn (array $row): bool => ! $known->covers($row['subject'], $row['hour'])));

        if ($left === []) {
            return [];
        }

        // With more known subjects than can be named in the read, known ones take the place of others in it, so these are
        // perhaps not all. Then no single one is told.
        if ($known->areAllBound() && count($left) <= self::MOST_LISTED) {
            return array_map(fn (array $row): self => self::of(
                $row['subject'],
                $row['hour'],
                array_diff_key($row, ['subject' => true, 'hour' => true]),
            ), $left);
        }

        return [self::of(
            AlertFinding::TOO_MANY,
            $left[0]['hour'],
            $known->areAllBound() && count($rows) >= KnownSubjectsDto::MOST_READ ? $countAll() : self::summarise($left),
        )];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{number: int, top: list<array<string, mixed>>}
     */
    private static function summarise(array $rows): array
    {
        usort($rows, fn (array $one, array $other): int => $other['count'] <=> $one['count']);

        return [
            'number' => count($rows),
            'top' => array_map(
                fn (array $row): array => array_intersect_key($row, ['label' => true, 'place' => true, 'count' => true]),
                array_slice($rows, 0, self::MOST_NAMED),
            ),
        ];
    }

    /**
     * PostgreSQL takes neither a NUL nor bytes that are no text into jsonb, and one such name would fail the whole
     * environment in every round.
     */
    private static function storable(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map(self::storable(...), $value),
            is_string($value) => mb_scrub(mb_substr(str_replace("\0", '␀', $value), 0, self::LONGEST_TEXT)),
            default => $value,
        };
    }
}
