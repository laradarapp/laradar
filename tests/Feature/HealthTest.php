<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Facades\DB;

it('answers the health check', function (): void {
    $this->get('/up')->assertOk();
});

it('is healthy while neither database can be reached', function (): void {
    $default = config('database.default');
    config([
        'database.connections.unreachable' => [...config("database.connections.{$default}"), 'port' => 1],
        'database.default' => 'unreachable',
        'laradar.clickhouse.port' => 1,
    ]);
    app()->forgetInstance(ClickHouse::class);

    try {
        // Otherwise a stopped database would restart the web process, which still accepts batches or answers 503.
        $status = $this->get('/up')->getStatusCode();

        expect($status)->toBe(200)
            ->and(fn () => DB::select('SELECT 1'))->toThrow(PDOException::class);
    } finally {
        config(['database.default' => $default]);
    }
});
