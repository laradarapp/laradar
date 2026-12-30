<?php

declare(strict_types=1);

/**
 * Each event type adds its table, its source name in the summary, whether it has a duration, and a record of a given
 * age and number. The number is both the trace id, by which the tests recognise a row, and the duration if it has one.
 */
dataset('recorded events', [
    'request' => [
        'request_events',
        'request',
        true,
        fn (int $daysAgo, int $number): string => requestRecord([
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
            'duration' => $number,
        ]),
    ],
]);
