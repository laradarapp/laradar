<?php

declare(strict_types=1);

return [
    'enabled' => true,

    'directories' => [
        app_path('Http/Controllers'),
        app_path('Http/Controllers/Web') => [
            'middleware' => ['web', 'auth'],
        ],
        app_path('Http/Controllers/Web/Environment') => [
            'middleware' => ['web', 'auth', 'set-environment', 'set-reporting-period'],
        ],
        app_path('Http/Controllers/Api') => [
            'prefix' => 'api',
            'middleware' => ['api', 'api-token'],
        ],
    ],

    'middleware' => [
        Illuminate\Routing\Middleware\SubstituteBindings::class,
    ],

    'scope-bindings' => null,
];
