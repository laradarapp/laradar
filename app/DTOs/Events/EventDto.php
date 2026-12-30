<?php

declare(strict_types=1);

namespace App\DTOs\Events;

/**
 * One record that can be stored.
 */
interface EventDto
{
    /**
     * @return string the table that holds this type
     */
    public static function table(): string;

    /**
     * The environment comes from the ingest token through the file name. Nothing in the record can change it.
     *
     * @param  array<mixed>  $record
     * @param  string  $line  the JSON object that the record was decoded from
     *
     * @throws UnreadableRecordException
     */
    public static function fromRecord(string $environmentUuid, array $record, string $line): self;

    /**
     * @return array<string, int|string> the values by column of the table. Columns that this type has no value for
     *                                   are absent, and take their default
     */
    public function toRow(): array;
}
