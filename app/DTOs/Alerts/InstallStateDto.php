<?php

declare(strict_types=1);

namespace App\DTOs\Alerts;

/**
 * What is wrong with the install itself, by one word for each fact.
 */
final readonly class InstallStateDto
{
    /** Batches wait for long. */
    public const string BACKLOG = 'backlog';

    public const string QUARANTINE = 'quarantine';

    /** The disk of the spool is almost full, so the drainer waits. */
    public const string DISK = 'disk';

    /** Ingest accepts no batches. */
    public const string REFUSING = 'refusing';

    /** ClickHouse lacks tables or views. */
    public const string TABLES = 'tables';

    /**
     * @param  array<string, array<string, mixed>>  $facts  what a message and the page say about each that holds
     * @param  list<string>  $unknown  those that could not be found out, which is not the same as fine
     */
    public function __construct(public array $facts, public array $unknown) {}

    /**
     * Whether events that an app sends are accepted and stored at once. Only then does silence come from the app.
     */
    public function storesEvents(): bool
    {
        return $this->unknown === [] && array_diff(array_keys($this->facts), [self::QUARANTINE]) === [];
    }

    /**
     * Whether ClickHouse can be asked about environments.
     */
    public function canBeRead(): bool
    {
        return ! isset($this->facts[self::TABLES]) && ! in_array(self::TABLES, $this->unknown, true);
    }
}
