<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Services\Spool\Spool;
use Illuminate\Support\Facades\Exceptions;

beforeEach(function (): void {
    $this->token = Environment::factory()->create()->token;
});

it('accepts a valid token without touching the spool, even while disk space is low', function (): void {
    config(['laradar.spool.min_free_bytes' => PHP_INT_MAX]);
    app()->forgetInstance(Spool::class);

    $this->withToken($this->token)->get('/api/v1/ingest')->assertNoContent();

    expect(file_exists($this->spoolPath()))->toBeFalse();
});

it('refuses a missing or unknown token', function (array $headers): void {
    $this->get('/api/v1/ingest', $headers)->assertStatus(401);
})->with([
    'missing' => [[]],
    'unknown' => [['Authorization' => 'Bearer ldr_unknown']],
]);

it('does not blame the token when PostgreSQL is down', function (): void {
    Exceptions::fake();
    $default = config('database.default');
    config([
        'database.connections.unreachable' => [...config("database.connections.{$default}"), 'port' => 1],
        'database.default' => 'unreachable',
    ]);

    $status = $this->withToken($this->token)->get('/api/v1/ingest')->getStatusCode();

    config(['database.default' => $default]);

    expect($status)->toBe(503);
});
