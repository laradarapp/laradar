<?php

declare(strict_types=1);

/**
 * Each event type adds its table, its source name in the summary, which both tables of jobs share, whether it has a duration, and a record of a given
 * age and number. The number is both the trace id, by which the tests recognise a row, and the duration if it has one.
 */
dataset('recorded events', [
    'request' => [
        'request_events',
        'request',
        true,
        fn (int $daysAgo, int $number): string => eventRecord('request', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
            'duration' => $number,
        ]),
    ],
    'query' => [
        'query_events',
        'query',
        true,
        fn (int $daysAgo, int $number): string => eventRecord('query', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
            'duration' => $number,
        ]),
    ],
    'outgoing_request' => [
        'outgoing_request_events',
        'outgoing_request',
        true,
        fn (int $daysAgo, int $number): string => eventRecord('outgoing_request', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
            'duration' => $number,
        ]),
    ],
    'exception' => [
        'exception_events',
        'exception',
        false,
        fn (int $daysAgo, int $number): string => eventRecord('exception', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
        ]),
    ],
    'cache_event' => [
        'cache_events',
        'cache_event',
        false,
        fn (int $daysAgo, int $number): string => eventRecord('cache_event', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
        ]),
    ],
    'log' => [
        'log_events',
        'log',
        false,
        fn (int $daysAgo, int $number): string => eventRecord('log', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
        ]),
    ],
    'queued_job' => [
        'queued_job_events',
        'job',
        false,
        fn (int $daysAgo, int $number): string => eventRecord('queued_job', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
        ]),
    ],
    'job_attempt' => [
        'job_attempt_events',
        'job',
        true,
        fn (int $daysAgo, int $number): string => eventRecord('job_attempt', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
            'duration' => $number,
        ]),
    ],
    'command' => [
        'command_events',
        'command',
        true,
        fn (int $daysAgo, int $number): string => eventRecord('command', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
            'duration' => $number,
        ]),
    ],
    'scheduled_task' => [
        'scheduled_task_events',
        'scheduled_task',
        true,
        fn (int $daysAgo, int $number): string => eventRecord('scheduled_task', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
            'duration' => $number,
        ]),
    ],
    'mail' => [
        'mail_events',
        'mail',
        true,
        fn (int $daysAgo, int $number): string => eventRecord('mail', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
            'duration' => $number,
        ]),
    ],
    'notification' => [
        'notification_events',
        'notification',
        true,
        fn (int $daysAgo, int $number): string => eventRecord('notification', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
            'duration' => $number,
        ]),
    ],
]);

/**
 * One type with a duration and one without, for what is too expensive to repeat for every type.
 */
dataset('recorded events with and without a duration', [
    'request' => [
        'request_events',
        'request',
        true,
        fn (int $daysAgo, int $number): string => eventRecord('request', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
            'duration' => $number,
        ]),
    ],
    'cache_event' => [
        'cache_events',
        'cache_event',
        false,
        fn (int $daysAgo, int $number): string => eventRecord('cache_event', [
            'timestamp' => (int) now()->subDays($daysAgo)->getPreciseTimestamp(6),
            'trace_id' => (string) $number,
        ]),
    ],
]);
