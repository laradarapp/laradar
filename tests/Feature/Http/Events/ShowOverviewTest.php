<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->url = "/environments/{$this->environment->uuid}/overview";
});

it('opens at once, and loads its figures afterwards', function (): void {
    $this->actingAs($this->user)->get("{$this->url}?period=7D")->assertOk()->assertInertia(
        fn (AssertableInertia $inertia): AssertableInertia => $inertia
            ->component('Events/Overview')
            ->where('team.id', $this->environment->team->id)
            ->where('environment.uuid', $this->environment->uuid)
            ->where('period', ['value' => '7D', 'width' => 21_600, 'now' => now()->getTimestamp()])
            ->where('periods', ['1H', '24H', '7D', '14D', '30D'])
            ->missing('summary')->missing('chart')->missing('table'),
    );

    $props = eventPage($this->user, $this->url);

    expect($props['summary']['events'])->toBe(0)
        ->and(array_map(fn (array $chart): int => count($chart['starts']), $props['chart']))
        ->toBe(['requests' => 24, 'exceptions' => 24, 'jobs' => 24])
        ->and($props['table'])->toBe(['exceptions' => [], 'jobs' => []]);
});

it('compares the requests with the period before', function (): void {
    $record = fn (int $hoursAgo): string => requestRecord(['timestamp' => (int) now()->subHours($hoursAgo)->getPreciseTimestamp(6)]);
    storeRecords($this->environment, [$record(1), $record(2), $record(3), $record(30), $record(31)]);

    expect(eventPage($this->user, $this->url)['summary']['requests'])->toMatchArray(['events' => 3, 'previous' => 2]);
});

it('is not empty while the only event is a queued job', function (): void {
    storeRecords($this->environment, [eventRecord('queued_job')]);

    $props = eventPage($this->user, $this->url);

    expect($props['summary']['events'])->toBe(1)
        ->and($props['summary']['jobs'])->toMatchArray(['queued' => 1, 'attempts' => 0])
        ->and($props['table']['jobs'])->toHaveCount(1)
        ->and($props['table']['jobs'][0])->toMatchArray(['job' => 'App\Jobs\ChargeCustomer', 'total' => 0, 'average' => null]);
});
