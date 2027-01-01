<?php

declare(strict_types=1);

namespace App\Services\ClickHouse;

use RuntimeException;

/**
 * Rows were stored, and looking for them still does not find them. Sending them again would add a copy each time.
 */
final class UnrecognisedRowsException extends RuntimeException
{
    public function __construct(public readonly string $table, public readonly string $day)
    {
        parent::__construct("Rows of {$table} are not recognised after they were stored.");
    }
}
