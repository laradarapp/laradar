<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\Spool;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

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

        $this->app->singleton(Spool::class, fn (): Spool => new Spool(
            root: config('laradar.spool.path'),
            minimumFreeBytes: $this->minimumFreeBytes(),
        ));

        // PostgreSQL raises an error for a value of the wrong type, so refuse it as an unknown address.
        // Routes are registered while providers boot, and only pick up patterns that already exist.
        Route::pattern('team', '[0-9]{1,18}');
        Route::pattern('environment', '[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}');
    }

    public function boot(): void
    {
        JsonResource::withoutWrapping();
    }

    /**
     * A mistyped floor must not become a lower one, or none.
     */
    private function minimumFreeBytes(): int
    {
        $value = config('laradar.spool.min_free_bytes');
        $bytes = ctype_digit((string) $value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

        if (is_bool($value) || $bytes === false) {
            throw new InvalidArgumentException(
                'LARADAR_SPOOL_MIN_FREE_BYTES must be a whole number of bytes, such as 5368709120.',
            );
        }

        return $bytes;
    }
}
