<?php

declare(strict_types=1);

use Illuminate\Routing\Middleware\SubstituteBindings;

return [
    'enabled' => true,

    // Every directory listed here must exist, or the package fails.
    'directories' => [
        app_path('Http/Controllers/Web') => [
            'middleware' => ['web'],
        ],
        app_path('Http/Controllers/Api') => [
            'prefix' => 'api',
            'middleware' => ['api'],
        ],
    ],

    'middleware' => [
        SubstituteBindings::class,
    ],

    'scope-bindings' => null,
];
