<?php

declare(strict_types=1);

use App\Actions\Events\SummariseEventsAction;
use App\Enums\Period;
use App\Models\Environment;
use App\Services\ClickHouse\Definitions\CacheDefinition;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\Definitions\JobDefinition;
use App\Services\ClickHouse\Definitions\RequestDefinition;
use App\Services\ClickHouse\Definitions\ScheduledTaskDefinition;
use App\Services\ClickHouse\EventScope;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();

    $this->summarise = fn (EventDefinition $definition, Period $period): array => app(SummariseEventsAction::class)(
        EventScope::forEnvironment($this->environment), $definition, $period->window(30),
    );
});

it('counts what each type shows', function (string $type, array $figures): void {
    [$definition, $tables] = eventDefinitions()[$type];
    storeEventGroups($this->environment->uuid, $tables, [1 => 16, 2 => 8], fn (): DateTimeInterface => now());

    foreach ([Period::Hour, Period::Day] as $period) {
        $summary = ($this->summarise)($definition, $period);

        expect(array_diff_key($summary, array_flip(['total_time', 'average', 'slowest', 'p95', 'p99'])))
            ->toBe([...$figures, 'previous' => 0]);
    }
})->with([
    ['requests', ['events' => 24, 'success' => 12, 'client_errors' => 3, 'server_errors' => 6]],
    ['queries', ['events' => 24, 'groups' => 2]],
    ['outgoing requests', ['events' => 24, 'success' => 10, 'client_errors' => 2, 'server_errors' => 6]],
    ['cache', ['events' => 24, 'reads' => 9, 'hits' => 6, 'misses' => 3, 'writes' => 5, 'deletes' => 4, 'groups' => 2]],
    ['exceptions', ['events' => 24, 'groups' => 2, 'unhandled' => 9, 'unhandled_groups' => 2, 'handled' => 15, 'users' => 3]],
    ['users', ['events' => 48, 'users' => 2, 'requests' => 24]],
    ['logs', ['events' => 24]],
    ['jobs', ['events' => 48, 'queued' => 24, 'attempts' => 24, 'processed' => 12, 'released' => 6, 'failed' => 6]],
    ['scheduled tasks', ['events' => 24, 'timed' => 10, 'processed' => 9, 'skipped' => 6, 'failed' => 9]],
    ['commands', ['events' => 24, 'successful' => 18, 'failed' => 6]],
    ['mail', ['events' => 24, 'groups' => 2]],
    ['notifications', ['events' => 24, 'groups' => 2]],
]);

it('measures durations over all groups of the window alone', function (string $type, Period $period): void {
    [$definition, $tables] = eventDefinitions()[$type];
    $timed = array_map(fn (Closure $columns): Closure => fn (int $group, int $number): array => [
        ...$columns($group, $number), 'duration' => ($number * 2 + $group) * 1_000,
    ], $tables);
    // 1 to 1,000 ms, one after the other in two groups.
    storeEventGroups($this->environment->uuid, $timed, [1 => 500, 2 => 500], fn (): DateTimeInterface => now());
    // Much slower, but in the window before.
    storeEventGroups($this->environment->uuid, $timed, [100_000 => 10], fn (): DateTimeInterface => now()
        ->toImmutable()->setTimestamp($period->window(30)->start - 1));

    $summary = ($this->summarise)($definition, $period);

    expect($summary['average'])->toBe(500_500)
        ->and($summary['slowest'])->toBe(1_000_000)
        ->and($summary['p95'])->toEqualWithDelta(950_000, 5_000)
        ->and($summary['p99'])->toEqualWithDelta(990_000, 5_000)
        ->and($summary['total_time'] ?? 500_500_000)->toBe(500_500_000)
        ->and($summary['previous'])->toBe(10);
})->with(['requests', 'queries', 'outgoing requests', 'commands', 'mail', 'notifications'])->with([Period::Hour, Period::Day]);

it('measures the attempts of jobs, and not the jobs that were queued', function (Period $period): void {
    storeJobs($this->environment->uuid, 1, 3, [1_000_000, 3_000_000]);

    expect(($this->summarise)(new JobDefinition, $period))->toMatchArray([
        'events' => 5, 'queued' => 3, 'attempts' => 2, 'average' => 2_000_000, 'p95' => 3_000_000,
    ]);

    // Enough to pull a percentile down, if they had a part in it.
    storeJobs($this->environment->uuid, 2, 60, []);

    expect(($this->summarise)(new JobDefinition, $period))->toMatchArray(['queued' => 63, 'average' => 2_000_000, 'p95' => 3_000_000]);
})->with([Period::Hour, Period::Day]);

it('measures only the runs of a task that have a duration, and counts all', function (Period $period): void {
    storeTaskRuns($this->environment->uuid, 1, [['processed', 1_000_000], ['failed', 3_000_000]]);
    $timed = ($this->summarise)(new ScheduledTaskDefinition, $period);

    storeTaskRuns($this->environment->uuid, 1, [['skipped', null], ['processed', null], ['failed', null]]);
    $all = ($this->summarise)(new ScheduledTaskDefinition, $period);

    expect($timed)->toMatchArray(['events' => 2, 'timed' => 2, 'average' => 2_000_000, 'p95' => 3_000_000])
        ->and($all)->toBe([...$timed, 'events' => 5, 'processed' => 2, 'skipped' => 1, 'failed' => 2]);

    // Enough to pull a percentile down, if they had a part in it.
    storeTaskRuns($this->environment->uuid, 2, array_fill(0, 60, ['processed', null]));

    expect(($this->summarise)(new ScheduledTaskDefinition, $period))->toBe([...$all, 'events' => 65, 'processed' => 62]);
})->with([Period::Hour, Period::Day]);

it('compares with exactly the buckets before', function (EventDefinition $definition, array $tables): void {
    foreach (Period::offered(30) as $period) {
        $environment = Environment::factory()->create();
        $window = $period->window(30);
        $store = fn (array $groups, int $first, int $last) => storeEventGroups(
            $environment->uuid, $tables, array_fill_keys($groups, 28),
            fn (int $number): DateTimeInterface => now()->toImmutable()->setTimestamp($number % 2 === 0 ? $first : $last),
        );
        $length = $window->count * $window->width;

        $store([1, 2, 3], $window->start, $window->end() - 1);

        if ($window->previousStart !== null) {
            $store([1, 2], $window->start - $length, $window->start - 1);
            $store([4], $window->start - $length - 1, $window->end());
        }

        $summary = app(SummariseEventsAction::class)(EventScope::forEnvironment($environment), $definition, $window);
        $ofOneGroup = ['events' => 28, 'reads' => 12, 'users' => 1, 'queued' => 28][$definition->headline()];

        expect($summary[$definition->headline()])->toBe(3 * $ofOneGroup, $period->value)
            ->and($summary['previous'])->toBe($window->previousStart === null ? null : 2 * $ofOneGroup, $period->value);
    }
})->with('event definitions');

it('has zeros without events', function (EventDefinition $definition): void {
    foreach ([Period::Hour, Period::Day] as $period) {
        expect(array_unique(($this->summarise)($definition, $period)))->toBe(['events' => 0]);
    }
})->with('event definitions');

it('counts events that the headline leaves out', function (): void {
    storeEventGroups($this->environment->uuid, ['cache_events' => fn (): array => ['key' => 'a', 'event' => 'write_failed']], [1 => 1], fn (): DateTimeInterface => now());

    expect(($this->summarise)(new CacheDefinition, Period::Day))->toMatchArray(['events' => 1, 'reads' => 0]);
});

it('has no comparison when the window before is no longer kept', function (): void {
    expect(($this->summarise)(new RequestDefinition, Period::ThirtyDays)['previous'])->toBeNull();
});

it('summarises one group alone, also in the comparison', function (EventDefinition&HasGroupPage $definition, array $tables, Period $period): void {
    $other = Environment::factory()->create();
    $window = $period->window(30);
    // Every other event is in the window before.
    $time = fn (int $number): DateTimeInterface => now()->toImmutable()->setTimestamp($number % 2 === 0 ? $window->start : $window->start - 1);
    storeEventGroups($this->environment->uuid, $tables, [1 => 16, 2 => 24], $time);
    storeEventGroups($other->uuid, $tables, [1 => 16], $time);
    $summarise = fn (Environment $environment, ?string $group): array => app(SummariseEventsAction::class)(
        EventScope::forEnvironment($environment), $definition, $window, $group,
    );

    // The headline of the cache counts reads only, which three of the eight events before are.
    $previous = $definition instanceof CacheDefinition ? 3 : 8;

    expect($summarise($this->environment, md5('1')))->toBe($summarise($other, null))->toMatchArray(['previous' => $previous])
        ->and(array_unique($summarise($this->environment, md5('3'))))->toBe(['events' => 0]);
})->with('definitions with a group page')->with([Period::Hour, Period::Day]);
