<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia;

/*
 * What every event page has in common. Each adds its address, its component and its default order.
 */
$eventPages = [
    'requests' => ['requests', 'Events/Requests', 'total'],
    'queries' => ['queries', 'Events/Queries', 'total'],
    'outgoing requests' => ['outgoing-requests', 'Events/OutgoingRequests', 'total'],
    'cache' => ['cache', 'Events/Cache', 'hits'],
    'jobs' => ['jobs', 'Events/Jobs', 'processed'],
    'commands' => ['commands', 'Events/Commands', 'total'],
    'scheduled tasks' => ['scheduled-tasks', 'Events/ScheduledTasks', 'processed'],
    'mail' => ['mail', 'Events/Mail', 'sent'],
    'notifications' => ['notifications', 'Events/Notifications', 'sent'],
    'exceptions' => ['exceptions', 'Events/Exceptions', 'total'],
    'users' => ['users', 'Events/Users', 'total'],
    'logs' => ['logs', 'Events/Logs', 'time'],
];

dataset('event pages', $eventPages);

// The overview has no table to search and sort.
dataset('event pages and overview', [
    ...$eventPages,
    'overview' => ['overview', 'Events/Overview'],
]);

beforeEach(function (): void {
    $this->freezeTime();
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->url = fn (string $page, string $query = ''): string => "/environments/{$this->environment->uuid}/{$page}{$query}";
});

it('opens at once, and loads its figures afterwards', function (string $page, string $component, string $sort): void {
    $this->actingAs($this->user)->get(($this->url)($page))->assertOk()->assertInertia(
        fn (AssertableInertia $inertia): AssertableInertia => $inertia
            ->component($component)
            ->where('team.id', $this->environment->team->id)
            ->where('environment.uuid', $this->environment->uuid)
            ->where('period', ['value' => '24H', 'width' => 3_600, 'now' => now()->getTimestamp()])
            ->where('periods', ['1H', '24H', '7D', '14D', '30D'])
            ->where('query', ['search' => '', 'sort' => $sort, 'descending' => true, 'open' => null, ...($page === 'logs' ? ['level' => null] : [])])
            ->missing('summary')->missing('chart')->missing('table')->missing('opened'),
    );

    $props = eventPage($this->user, ($this->url)($page));

    expect($props['summary']['events'])->toBe(0)
        ->and($props['chart']['starts'])->toHaveCount(24)
        ->and($props['table'])->toBe(['rows' => [], 'total' => 0, 'page' => 1, 'per_page' => 25]);
})->with('event pages');

it('opens the same view from a shared address', function (string $page, string $component, string $sort): void {
    $props = eventPage($this->user, ($this->url)($page, "?period=7D&search=%20Zo%C3%AB&sort={$sort}&direction=asc&page=2&level=error"));

    expect($props['period']['value'])->toBe('7D')
        ->and($props['chart']['starts'])->toHaveCount(28)
        ->and($props['query'])->toBe([
            'search' => 'Zoë', 'sort' => $sort, 'descending' => false, 'open' => null, ...($page === 'logs' ? ['level' => 'error'] : []),
        ]);
})->with('event pages');

it('shows the default for whatever it cannot use', function (string $query): void {
    $props = eventPage($this->user, ($this->url)('requests', $query));

    expect($props['period']['value'])->toBe('24H')
        ->and($props['query'])->toBe(['search' => '', 'sort' => 'total', 'descending' => true, 'open' => null])
        ->and($props['table']['page'])->toBe(1);
})->with([
    'unknown' => '?period=2Y&sort=status;DROP&direction=sideways&page=x',
    'an unknown column, in ascending order' => '?sort=environment_uuid&direction=asc',
    'a period beyond the retention' => '?period=90D',
    'lists' => '?period[]=7D&search[]=a&sort[]=p95&direction[]=asc&page[]=2',
    'bytes that are no text' => '?period=%FF&search=%FF&sort=%FF&page=%FF',
    'a page before the first' => '?page=0',
    'an open row that is a list' => '?open[]='.str_repeat('a', 32),
    'an open row that is too short' => '?open='.str_repeat('a', 31),
    'an open row in capitals' => '?open='.str_repeat('A', 32),
    'an open row that is no text' => '?open=%FF',
    'a page past the last' => '?page=1000001',
]);

it('opens no row on the page of the log lines', function (): void {
    $props = eventPage($this->user, ($this->url)('logs', '?open='.str_repeat('a', 32)));

    expect($props['query']['open'])->toBeNull()->and($props)->not->toHaveKey('opened');
});

it('cuts a search that is too long', function (): void {
    $props = eventPage($this->user, ($this->url)('requests', '?search='.str_repeat('%C3%AB', 201)));

    expect($props['query']['search'])->toBe(str_repeat('ë', 200));
});

it('offers every period that events are kept for', function (): void {
    config(['laradar.retention_days' => 90]);

    expect(eventPage($this->user, ($this->url)('requests', '?period=90D')))->toMatchArray([
        'period' => ['value' => '90D', 'width' => 86_400, 'now' => now()->getTimestamp()],
        'periods' => ['1H', '24H', '7D', '14D', '30D', '60D', '90D'],
    ]);
});

describe('when ClickHouse is unreachable', function (): void {
    beforeEach(function (): void {
        config(['laradar.clickhouse.port' => 1]);
        app()->forgetInstance(ClickHouse::class);
        Exceptions::fake();
    });

    it('says that there are no figures, after asking once', function (string $page): void {
        $props = eventPage($this->user, ($this->url)($page));

        expect($props['environment']['uuid'])->toBe($this->environment->uuid)
            ->and(array_intersect_key($props, ['summary' => 0, 'chart' => 0, 'table' => 0]))
            ->toBe(['summary' => null, 'chart' => null, 'table' => null]);

        Exceptions::assertReported(ClickHouseException::class);
        Exceptions::assertReportedCount(1);
    })->with('event pages and overview');
});

it('refuses a non-member, also when only the figures are asked for', function (string $page, string $component): void {
    $this->actingAs(User::factory()->create());

    $this->get(($this->url)($page))->assertForbidden();
    $this->get(($this->url)($page), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => 'summary,chart,table',
    ])->assertForbidden();
})->with('event pages and overview');
