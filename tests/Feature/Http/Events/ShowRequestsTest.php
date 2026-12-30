<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();

    $this->record = fn (int $hoursAgo, string $method, string $domain, string $path, int $status, int $duration): string => eventRecord('request', [
        'timestamp' => (int) now()->subHours($hoursAgo)->getPreciseTimestamp(6),
        'method' => $method, 'domain' => $domain, 'path' => $path, 'status' => $status, 'duration' => $duration,
    ]);
    $this->show = fn (string $query = ''): array => eventPage($this->user, "/environments/{$this->environment->uuid}/requests{$query}");
});

it('shows how each route performed', function (): void {
    storeRecords($this->environment, [
        ($this->record)(0, 'GET', '', '/orders', 200, 1_000),
        ($this->record)(2, 'GET', '', '/orders', 302, 3_000),
        ($this->record)(2, 'GET', '', '/orders', 500, 8_000),
        ($this->record)(0, 'POST', 'api.example.com', '/orders', 422, 4_000),
        ($this->record)(0, 'GET', '', '', 404, 500),
        // The day before.
        ($this->record)(30, 'GET', '', '/orders', 200, 90_000),
        ($this->record)(30, 'GET', '', '/orders', 200, 90_000),
    ]);

    $props = ($this->show)();

    expect($props['summary'])->toBe([
        'events' => 5, 'success' => 2, 'client_errors' => 2, 'server_errors' => 1,
        'average' => 3_300, 'slowest' => 8_000, 'p95' => 8_000, 'p99' => 8_000, 'previous' => 2,
    ])->and(array_map(fn (array $numbers): array => array_slice($numbers, -3), $props['chart']['series']))->toBe([
        'success' => [1, 0, 1], 'client_errors' => [0, 0, 2], 'server_errors' => [1, 0, 0],
    ])->and($props['table'])->toMatchArray(['total' => 3, 'page' => 1, 'per_page' => 25]);

    [$orders, $second, $third] = $props['table']['rows'];
    $others = collect([$second, $third])->sortByDesc('average')->values()->map(fn (array $row): array => array_diff_key($row, ['id' => 0]));

    expect($orders)->toMatchArray([
        'method' => 'GET', 'route' => '/orders', 'success' => 2, 'client_errors' => 0, 'server_errors' => 1,
        'total' => 3, 'average' => 4_000, 'p95' => 8_000,
    ])->and($others[0])->toMatchArray(['method' => 'POST', 'route' => 'api.example.com/orders', 'client_errors' => 1, 'total' => 1])
        ->and($others[1])->toMatchArray(['method' => 'GET', 'route' => '', 'client_errors' => 1, 'total' => 1]);
});

it('narrows and orders the table, but not the figures', function (): void {
    storeRecords($this->environment, [
        ($this->record)(0, 'GET', '', '/orders', 200, 1_000),
        ($this->record)(0, 'GET', '', '/orders/{order}', 200, 2_000),
        ($this->record)(0, 'GET', '', '/login', 200, 9_000),
    ]);

    foreach (['asc' => ['/orders', '/orders/{order}'], 'desc' => ['/orders/{order}', '/orders']] as $direction => $routes) {
        $props = ($this->show)("?search=ORDERS&sort=average&direction={$direction}");

        expect(array_column($props['table']['rows'], 'route'))->toBe($routes)
            ->and($props['table']['total'])->toBe(2)
            ->and($props['summary']['events'])->toBe(3);
    }
});

it('shows the last hour by the minute', function (): void {
    storeRecords($this->environment, [($this->record)(0, 'GET', '', '/orders', 200, 1_000)]);

    $props = ($this->show)('?period=1H');

    expect($props['chart']['starts'])->toHaveCount(60)
        ->and(array_slice($props['chart']['series']['success'], -2))->toBe([0, 1])
        ->and($props['table']['rows'][0]['total'])->toBe(1);
});
