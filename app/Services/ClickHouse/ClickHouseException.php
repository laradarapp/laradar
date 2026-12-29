<?php

declare(strict_types=1);

namespace App\Services\ClickHouse;

use RuntimeException;

/**
 * Replaces every exception of the ClickHouse client, whose messages contain the full SQL and row data.
 * The original is deliberately not chained, or a logger would print it.
 */
final class ClickHouseException extends RuntimeException
{
    public function __construct(string $message, int $code, public readonly ?string $errorName)
    {
        parent::__construct($message, $code);
    }
}
