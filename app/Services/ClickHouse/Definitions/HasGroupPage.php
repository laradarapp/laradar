<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * An event type whose groups have a page of their own, which lists every single event. Everything here is SQL, so it must
 * stay constant, as in EventDefinition.
 */
interface HasGroupPage
{
    /**
     * What a request may sort the events by, as far as the type has such a column.
     */
    public const array EVENT_SORTS = ['time', 'duration'];

    /**
     * @return list<string> the columns of the table that name a group
     */
    public function groupName(): array;

    /**
     * @return string the table with the events themselves, or a query in brackets, as `r`
     */
    public function eventTable(): string;

    /**
     * @return array<string, string> the columns of one event by name. `execution` is the id of what it belongs to
     */
    public function eventColumns(): array;

    /**
     * Whether an event is not an execution itself but was run by one, which the list then names.
     */
    public function isRunByOther(): bool;
}
