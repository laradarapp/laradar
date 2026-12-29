<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ClickHouse::class, fn (): ClickHouse => new ClickHouse(
            host: config('laradar.clickhouse.host'),
            port: config('laradar.clickhouse.port'),
            database: config('laradar.clickhouse.database'),
            username: config('laradar.clickhouse.username'),
            password: config('laradar.clickhouse.password'),
        ));
    }

    public function boot(): void
    {
        // PostgreSQL raises an error for a value of the wrong type, so refuse it as an unknown address.
        Route::pattern('team', '[0-9]{1,18}');
        Route::pattern('environment', '[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}');
    }
}
