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
    /**
     * The errors ClickHouse returns because the data of a row cannot be parsed or converted. Every other one,
     * known or not, may be an outage. Keep this list short: a refused batch waits for an operator.
     */
    private const array BAD_DATA_CODES = [
        6, // CANNOT_PARSE_TEXT
        26, // CANNOT_PARSE_QUOTED_STRING
        27, // CANNOT_PARSE_INPUT_ASSERTION_FAILED
        41, // CANNOT_PARSE_DATETIME
        72, // CANNOT_PARSE_NUMBER
        131, // TOO_LARGE_STRING_SIZE
        376, // CANNOT_PARSE_UUID
    ];

    public function __construct(string $message, int $code, public readonly ?string $errorName)
    {
        parent::__construct($message, $code);
    }

    /**
     * The name proves that ClickHouse raised the error. Curl's own codes overlap: 6 is also an unknown host.
     */
    public function isBadData(): bool
    {
        return $this->errorName !== null && in_array($this->code, self::BAD_DATA_CODES, true);
    }
}
