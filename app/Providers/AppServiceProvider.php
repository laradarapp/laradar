<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\ClickHouse\ClickHouse;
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
}
