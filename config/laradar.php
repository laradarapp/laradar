<?php

declare(strict_types=1);

return [
    'clickhouse' => [
        'host' => env('CLICKHOUSE_HOST', '127.0.0.1'),
        'port' => (int) env('CLICKHOUSE_PORT', 8123),
        'database' => env('CLICKHOUSE_DATABASE', 'laradar'),
        'username' => env('CLICKHOUSE_USERNAME', 'default'),
        'password' => env('CLICKHOUSE_PASSWORD', ''),
    ],

    // Whole days that events are kept, from 1 to 90. The drainer applies it each time it starts, and lowering it
    // deletes data for good. Not cast to an integer, which would turn "30d" into 30: AppServiceProvider refuses it.
    'retention_days' => env('LARADAR_RETENTION_DAYS', 30),

    // Accepted batches wait here until ClickHouse has them. The web process and the drainer share it.
    'spool' => [
        'path' => env('LARADAR_SPOOL_PATH', storage_path('spool')),
        // Below this, ingest answers 503 and the watchers keep their batches. 5 GB, and never
        // less than Spool::LEAST_FLOOR_BYTES, which keeps room for the drainer. Not cast to an
        // integer, which would turn "5GB" into 5: AppServiceProvider refuses anything but a whole number.
        'min_free_bytes' => env('LARADAR_SPOOL_MIN_FREE_BYTES', 5 * 1024 ** 3),
    ],

    // Who gets a mail when this install itself is in trouble. Empty, or anything that is no address: nobody does.
    'operator_email' => env('LARADAR_OPERATOR_EMAIL', ''),
];
