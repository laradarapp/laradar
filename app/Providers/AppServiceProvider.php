<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Alerts\CheckInstallAction;
use App\Actions\Alerts\EvaluateEnvironmentAction;
use App\Actions\Alerts\PruneAlertsAction;
use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\RepairBatchAction;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\Spool;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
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

        $this->app->when([ApplyRetentionAction::class, RepairBatchAction::class, EvaluateEnvironmentAction::class, PruneAlertsAction::class])
            ->needs('$days')->give(fn (): int => $this->retentionDays());

        // A closure, so that a wrong floor stops laradar:notify, and not the pages or commands that never ask for it.
        $this->app->when(CheckInstallAction::class)->needs('$minimumFreeBytes')->give(fn (): int => $this->minimumFreeBytes());

        // PostgreSQL raises an error for a value of the wrong type, so refuse it as an unknown address.
        // Routes are registered while providers boot, and only pick up patterns that already exist.
        Route::pattern('team', '[0-9]{1,18}');
        Route::pattern('user', '[0-9]{1,18}');
        Route::pattern('invitation', '[0-9]{1,18}');
        Route::pattern('environment', '[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}');
        // Of an invitation or a password reset. Shorter ones match too, so that a link that was cut off still leads to
        // the page that refuses it.
        Route::pattern('token', '[A-Za-z0-9]{1,100}');
    }

    public function boot(): void
    {
        JsonResource::withoutWrapping();

        // For new passwords only. Shorter ones from before keep working.
        Password::defaults(fn (): Password => Password::min(12));

        // The web process has no other start-up to refuse a bad value at. Of the commands only the drainer and
        // the notifier do, through their actions, so that the others can still clear a cached one.
        if (! $this->app->runningInConsole()) {
            $this->retentionDays();
        }
    }

    /**
     * A mistyped retention must not become a shorter one: that would delete data.
     */
    private function retentionDays(): int
    {
        $days = $this->wholeNumber(config('laradar.retention_days'));

        if ($days === null || $days < 1 || $days > 90) {
            throw new InvalidArgumentException('LARADAR_RETENTION_DAYS must be a whole number of days from 1 to 90.');
        }

        return $days;
    }

    /**
     * A mistyped floor must not become a lower one, or none.
     */
    private function minimumFreeBytes(): int
    {
        return $this->wholeNumber(config('laradar.spool.min_free_bytes')) ?? throw new InvalidArgumentException(
            'LARADAR_SPOOL_MIN_FREE_BYTES must be a whole number of bytes, such as 5368709120.',
        );
    }

    private function wholeNumber(mixed $value): ?int
    {
        $number = ! is_bool($value) && ctype_digit((string) $value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

        return $number === false ? null : $number;
    }
}
