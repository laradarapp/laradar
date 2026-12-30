<?php

declare(strict_types=1);

use App\Actions\Events\ListRecentRequestsAction;
use App\DTOs\Events\RequestEventDto;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->freezeTime();
    $this->store = function (Environment $environment, int $count): void {
        $rows = array_map(fn (int $second): array => (new RequestEventDto(
            environmentUuid: $environment->uuid,
            timestamp: now()->subHour()->addSeconds($second)->getTimestamp() * 1_000_000,
            traceId: 'trace',
            executionId: "{$environment->name}-{$second}",
            user: '',
            duration: 1_000,
            method: 'GET',
            domain: '',
            path: '/',
            status: 200,
        ))->toRow(), range(1, $count));

        shuffle($rows);
        app(ClickHouse::class)->insert('request_events', $rows, Str::uuid7().':request_events');
    };

    $this->list = fn (Environment $environment): array => app(ListRecentRequestsAction::class)(EventScope::forEnvironment($environment));
});

it('lists the latest 100 requests of one environment, newest first', function (): void {
    $mine = Environment::factory()->create(['name' => 'mine']);
    $other = Environment::factory()->create(['name' => 'other']);
    ($this->store)($mine, 105);
    ($this->store)($other, 110);

    expect(array_column(($this->list)($mine), 'execution_id'))
        ->toBe(array_map(fn (int $second): string => "mine-{$second}", range(105, 6)));
});

it('fails instead of returning nothing when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->list)(Environment::factory()->create());
})->throws(ClickHouseException::class);
