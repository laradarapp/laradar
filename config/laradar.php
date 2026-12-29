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

    // Accepted batches wait here until ClickHouse has them. The web process and the drainer share it.
    'spool' => [
        'path' => env('LARADAR_SPOOL_PATH', storage_path('spool')),
    ],
];
