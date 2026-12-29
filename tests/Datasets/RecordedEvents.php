<?php

declare(strict_types=1);

/**
 * Each event type adds its table, its source name in the summary, and a record of a given age and duration.
 */
dataset('recorded events', [
    'request' => [
        'request_events',
        'request',
        fn (int $daysAgo, int $duration): string => requestRecord([
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'duration' => $duration,
        ]),
    ],
]);
