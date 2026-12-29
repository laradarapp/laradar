<?php

declare(strict_types=1);

return [
    'ssr' => [
        'enabled' => false,
    ],

    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [resource_path('js/Pages')],
        'extensions' => ['vue'],
    ],

    // They write every response's props, such as ingest tokens, to a file.
    'devtools' => [
        'enabled' => false,
    ],
];
