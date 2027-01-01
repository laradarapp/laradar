<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Logs a failed query without any of its values. PostgreSQL quotes them in its own message, such as an address that exists
 * already, so that message is kept only for a connection that failed.
 */
final class ReportFailedQuery
{
    private const string CONNECTION_FAILED = 'SQLSTATE[08';

    public function __invoke(QueryException $exception): void
    {
        $message = $exception->getPrevious()?->getMessage() ?? '';

        Log::error('A query to PostgreSQL failed.', [
            'error' => $exception::class,
            'sqlstate' => $exception->errorInfo[0] ?? $exception->getCode(),
            'sql' => $exception->getSql(),
            'at' => $this->place($exception),
            ...(str_starts_with($message, self::CONNECTION_FAILED) ? ['message' => $message] : []),
        ]);
    }

    /**
     * @return string|null the first line of our own code that led to the query
     */
    private function place(QueryException $exception): ?string
    {
        foreach ($exception->getTrace() as $frame) {
            if (str_starts_with($frame['file'] ?? '', app_path())) {
                return "{$frame['file']}:{$frame['line']}";
            }
        }

        return null;
    }
}
