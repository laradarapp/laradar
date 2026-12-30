<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

it('can cache the routes, which needs every name to be unique', function (): void {
    // What route:cache does before it writes its file.
    $routes = Route::getRoutes();

    foreach ($routes as $route) {
        $route->prepareForSerialization();
    }

    expect($routes->compile()['attributes'])->toHaveCount(count($routes->getRoutes()));
});
