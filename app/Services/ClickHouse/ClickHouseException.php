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

    /** What the error says about a statement that was too large for the time or the memory of the server. */
    private const array TOO_LARGE_CODES = [
        159, // TIMEOUT_EXCEEDED
        241, // MEMORY_LIMIT_EXCEEDED
    ];

    /**
     * @param  bool  $neverQuarantines  for everything but sending rows: whatever its code, the batch must be tried again
     */
    public function __construct(
        string $message,
        int $code,
        public readonly ?string $errorName,
        private readonly bool $neverQuarantines = false,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * The name proves that ClickHouse raised the error. Curl's own codes overlap: 6 is also an unknown host.
     */
    public function isBadData(): bool
    {
        return ! $this->neverQuarantines && $this->errorName !== null && in_array($this->code, self::BAD_DATA_CODES, true);
    }

    /**
     * Whether smaller statements could succeed. Without a name the code is curl's, whose own timeout is 28.
     */
    public function isTooLarge(): bool
    {
        return $this->errorName === null
            ? $this->code === CURLE_OPERATION_TIMEDOUT
            : in_array($this->code, self::TOO_LARGE_CODES, true);
    }

    /**
     * Whether the user of ClickHouse lacks a right.
     */
    public function isDenied(): bool
    {
        return $this->errorName !== null && $this->code === 497; // ACCESS_DENIED
    }
}
