<?php

declare(strict_types=1);

use App\Http\Middleware\ApiTokenAuthentication;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetEnvironmentContext;
use App\Http\Middleware\SetReportingPeriod;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'set-environment' => SetEnvironmentContext::class,
            'set-reporting-period' => SetReportingPeriod::class,
            'api-token' => ApiTokenAuthentication::class,
        ]);
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
