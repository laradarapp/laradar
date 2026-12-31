<?php

declare(strict_types=1);

use App\Actions\Events\BuildEventPageAction;
use App\Actions\Events\BuildOverviewAction;
use App\DTOs\Events\EventPageQueryDto;
use App\DTOs\Events\TableQueryDto;
use App\Enums\Period;
use App\Http\Resources\Events\ExceptionGroupResource;
use App\Http\Resources\Events\JobResource;
use App\Http\Resources\Events\RouteResource;
use App\Models\Environment;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\EventScope;
use Inertia\DeferProp;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    [$this->environment, $this->other] = Environment::factory()->count(2)->create();

    $this->query = fn (Period $period, string $sort): EventPageQueryDto => new EventPageQueryDto(
        $period, Period::offered(30), new TableQueryDto($period->window(30), search: '', sort: $sort, descending: true, page: 1),
    );
    $this->resolve = fn (array $props): array => array_map(
        fn (DeferProp $prop): array => $prop(), array_intersect_key($props, ['summary' => 0, 'chart' => 0, 'table' => 0]),
    );
    $this->overview = fn (Period $period): array => ($this->resolve)(app(BuildOverviewAction::class)(
        EventScope::forEnvironment($this->environment), ($this->query)($period, 'total'),
    ));
    // The page of one type, in the order of the overview.
    $this->page = fn (EventDefinition $definition, string $resource, Period $period): array => ($this->resolve)(
        app(BuildEventPageAction::class)(
            EventScope::forEnvironment($this->environment), $definition, ($this->query)($period, 'total'), $resource,
        ),
    );
    $this->store = function (Environment $environment, Period $period, array $counts): void {
        $window = $period->window(30);

        foreach (['requests', 'exceptions', 'jobs'] as $type) {
            storeEventGroups($environment->uuid, eventDefinitions()[$type][1], $counts, fn (int $number): DateTimeInterface => now()
                ->toImmutable()->setTimestamp($number % 3 === 0 ? $window->start - 1 : $window->end() - 1 - $number * $window->width));
        }
    };
});

it('shows the figures of the pages it leads to, and of no other environment', function (Period $period): void {
    ($this->store)($this->environment, $period, array_combine(range(1, 7), range(6, 18, 2)));
    $alone = ($this->overview)($period);
    ($this->store)($this->other, $period, [1 => 30, 8 => 30]);

    $overview = ($this->overview)($period);
    $requests = ($this->page)(eventDefinitions()['requests'][0], RouteResource::class, $period);
    $exceptions = ($this->page)(eventDefinitions()['exceptions'][0], ExceptionGroupResource::class, $period);
    $jobs = ($this->page)(eventDefinitions()['jobs'][0], JobResource::class, $period);

    expect($overview)->toBe($alone)
        ->and($overview['summary'])->toBe([
            'events' => $requests['summary']['events'] + $exceptions['summary']['events'] + $jobs['summary']['events'],
            'requests' => $requests['summary'],
            'exceptions' => $exceptions['summary'],
            'jobs' => $jobs['summary'],
        ])
        ->and($overview['summary']['requests']['events'])->toBeGreaterThan(0)
        ->and($overview['chart']['requests']['starts'])->toBe($requests['chart']['starts'])
        ->and(array_diff_key($overview['chart']['requests']['series'], ['p95' => 0]))->toBe($requests['chart']['series'])
        ->and(max($overview['chart']['requests']['series']['p95']))->toBeGreaterThan(0)
        ->and($overview['chart']['exceptions'])->toBe($exceptions['chart'])
        ->and(max(array_merge(...array_values($overview['chart']['exceptions']['series']))))->toBeGreaterThan(0)
        ->and($overview['chart']['jobs'])->toBe($jobs['chart'])
        ->and(max(array_merge(...array_values($overview['chart']['jobs']['series']))))->toBeGreaterThan(0)
        ->and($overview['table'])->toBe([
            'exceptions' => array_slice($exceptions['table']['rows'], 0, 5),
            'jobs' => array_slice($jobs['table']['rows'], 0, 5),
        ])
        ->and($overview['table']['exceptions'])->toHaveCount(5)
        ->and($overview['table']['jobs'])->toHaveCount(5);
})->with(Period::offered(30));

it('lists the jobs with the most attempts, however many there are', function (): void {
    // The more attempts, the fewer of them succeed.
    storeEventGroups($this->environment->uuid, ['job_attempt_events' => fn (int $group, int $number): array => [
        'class' => "App\\Jobs\\J{$group}", 'outcome' => $number < 27 - $group ? 'processed' : 'failed',
    ]], array_combine(range(1, 26), range(1, 26)), fn (): DateTimeInterface => now());

    expect(array_column(($this->overview)(Period::Day)['table']['jobs'], 'total', 'job'))->toBe([
        'App\Jobs\J26' => 26, 'App\Jobs\J25' => 25, 'App\Jobs\J24' => 24, 'App\Jobs\J23' => 23, 'App\Jobs\J22' => 22,
    ]);
});
