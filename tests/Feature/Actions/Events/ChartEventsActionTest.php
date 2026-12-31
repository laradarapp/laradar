<?php

declare(strict_types=1);

use App\Actions\Events\ChartEventsAction;
use App\Actions\Events\SummariseEventsAction;
use App\DTOs\Events\WindowDto;
use App\Enums\Period;
use App\Models\Environment;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\Definitions\RequestDefinition;
use App\Services\ClickHouse\EventScope;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();

    $this->chart = fn (EventDefinition $definition, Period $period): array => app(ChartEventsAction::class)(
        EventScope::forEnvironment($this->environment), $definition, $period->window(30),
    );
});

it('has a number for every bucket, and zero where nothing happened', function (Period $period): void {
    $window = $period->window(30);
    $times = [
        // The last second of the third bucket, and the first of the current one.
        $window->start + 3 * $window->width - 1,
        $window->end() - $window->width,
        // Outside the window, on both sides.
        $window->start - 1,
        $window->end(),
    ];

    foreach (eventDefinitions() as $type => [$definition, $tables]) {
        storeEventGroups($this->environment->uuid, $tables, [2 => 48], fn (int $number): DateTimeInterface => now()
            ->toImmutable()->setTimestamp($times[intdiv($number, 12)]));

        $chart = ($this->chart)($definition, $period);

        expect($chart['starts'])->toBe(array_map(
            fn (int $bucket): int => $window->start + $bucket * $window->width, range(0, $window->count - 1),
        ))->and(array_keys($chart['series']))->toBe(array_keys($definition->series()));

        foreach ($chart['series'] as $name => $numbers) {
            expect($numbers)->toHaveCount($window->count)
                ->and(array_keys(array_filter($numbers)))->toBe([2, $window->count - 1], "{$name} of {$type}");
        }
    }
})->with(Period::offered(30));

it('stacks what each type counts', function (string $type, array $series): void {
    [$definition, $tables] = eventDefinitions()[$type];
    storeEventGroups($this->environment->uuid, $tables, [1 => 16, 2 => 16], fn (): DateTimeInterface => now());

    foreach ([Period::Hour, Period::Day] as $period) {
        expect(array_map(array_sum(...), ($this->chart)($definition, $period)['series']))->toBe($series);
    }
})->with([
    ['requests', ['success' => 16, 'client_errors' => 4, 'server_errors' => 8]],
    ['queries', ['total' => 32]],
    ['outgoing requests', ['success' => 14, 'client_errors' => 2, 'server_errors' => 8]],
    ['cache', ['hits' => 8, 'misses' => 4]],
    ['exceptions', ['handled' => 20, 'unhandled' => 12]],
    // Users, not events: both sent sixteen requests and caused sixteen exceptions.
    ['users', ['users' => 2]],
    ['logs', ['info' => 16, 'warning' => 6, 'error' => 10]],
    // Attempts, not the jobs that were queued.
    ['jobs', ['processed' => 16, 'released' => 8, 'failed' => 8]],
    ['scheduled tasks', ['processed' => 12, 'skipped' => 8, 'failed' => 12]],
    ['commands', ['successful' => 24, 'failed' => 8]],
    ['mail', ['sent' => 32]],
    ['notifications', ['sent' => 32]],
]);

it('adds the p95 of each bar only when it is asked for', function (Period $period): void {
    $scope = EventScope::forEnvironment($this->environment);
    $window = $period->window(30);
    $firstBar = $window->end() - 3 * $window->width;
    // A quick and a slow bar with an empty one between them, in several groups each.
    storeEventGroups($this->environment->uuid, ['request_events' => fn (int $group, int $number): array => [
        'method' => 'GET', 'path' => "/{$group}", 'status' => 200, 'duration' => $number % 2 === 0 ? 1_000 + $number : 900_000 + $number * $group,
    ]], [1 => 40, 2 => 30], fn (int $number): DateTimeInterface => now()->toImmutable()
        ->setTimestamp($firstBar + $number % 2 * 2 * $window->width));

    $definition = new RequestDefinition;
    $chart = app(ChartEventsAction::class)($scope, $definition, $window, $definition->seriesWithP95());
    $p95OfBar = fn (int $start): int => app(SummariseEventsAction::class)(
        $scope, $definition, new WindowDto(start: $start, width: $window->width, count: 1, previousStart: null),
    )['p95'];

    expect(array_slice($chart['series']['p95'], -3))->toBe([$p95OfBar($firstBar), 0, $p95OfBar($firstBar + 2 * $window->width)])
        ->and($chart['series']['p95'][$window->count - 3])->toBeBetween(1_030, 1_040)
        ->and(array_diff_key($chart['series'], ['p95' => 0]))->toBe(($this->chart)($definition, $period)['series']);
})->with(Period::offered(30));

it('counts one group alone', function (EventDefinition&HasGroupPage $definition, array $tables): void {
    $other = Environment::factory()->create();
    storeEventGroups($this->environment->uuid, $tables, [1 => 16, 2 => 24], fn (): DateTimeInterface => now());
    storeEventGroups($other->uuid, $tables, [1 => 16], fn (): DateTimeInterface => now());

    foreach ([Period::Hour, Period::Day] as $period) {
        $chart = fn (Environment $environment, ?string $group): array => app(ChartEventsAction::class)(
            EventScope::forEnvironment($environment), $definition, $period->window(30), group: $group,
        );

        expect($chart($this->environment, md5('1')))->toBe($chart($other, null))
            ->and($chart($this->environment, md5('3')))->toBe($chart($other, md5('3')));
    }
})->with('definitions with a group page');
