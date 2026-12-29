<?php

declare(strict_types=1);

use App\Actions\Ingest\ApplyRetentionAction;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Env;

beforeEach(function (): void {
    // Reads the setting as a process does that starts with this environment variable.
    $this->configure = function (string $value): void {
        Env::getRepository()->set('LARADAR_RETENTION_DAYS', $value);

        try {
            config(['laradar.retention_days' => (require config_path('laradar.php'))['retention_days']]);
        } finally {
            Env::getRepository()->clear('LARADAR_RETENTION_DAYS');
        }
    };

    $this->startWebProcess = function (): void {
        $isRunningInConsole = new ReflectionProperty(app(), 'isRunningInConsole');
        $isRunningInConsole->setValue(app(), false);

        try {
            (new AppServiceProvider(app()))->boot();
        } finally {
            $isRunningInConsole->setValue(app(), true);
        }
    };

    $this->days = fn (): int => (new ReflectionProperty(ApplyRetentionAction::class, 'days'))
        ->getValue(app(ApplyRetentionAction::class));
});

it('keeps events for 30 days unless told otherwise', function (): void {
    expect((require config_path('laradar.php'))['retention_days'])->toBe(30)
        ->and(($this->days)())->toBe(30);
});

it('accepts 1 to 90 days', function (string $value): void {
    ($this->configure)($value);
    ($this->startWebProcess)();

    expect(($this->days)())->toBe((int) $value);
})->with(['1', '90']);

it('refuses to start the drainer and the web process with any other value', function (string $value): void {
    ($this->configure)($value);
    $message = 'LARADAR_RETENTION_DAYS must be a whole number of days from 1 to 90.';

    expect(fn () => $this->artisan('laradar:drain --once'))->toThrow(InvalidArgumentException::class, $message)
        ->and($this->spoolPath())->not->toBeDirectory()
        ->and($this->startWebProcess)->toThrow(InvalidArgumentException::class, $message);

    // Other commands still work, so that a cached value can be cleared.
    (new AppServiceProvider(app()))->boot();
})->with(['0', '91', '-1', '30.5', '30d', '', 'true', 'null']);
