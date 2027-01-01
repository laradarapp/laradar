<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/*
 * What the pages of one group have in common. Each adds its path, a record of the type, and what names its group.
 */
function groupPages(): array
{
    return [
        'requests' => ['requests', 'request', ['domain' => '', 'path' => '/checkout', 'method' => 'POST'], ['method' => 'POST', 'route' => '/checkout']],
        'queries' => ['queries', 'query', ['sql' => 'select 1', 'connection' => 'pgsql'], ['query' => 'select 1', 'connection' => 'pgsql']],
        'outgoing requests' => ['outgoing-requests', 'outgoing_request', ['host' => 'api.example.com'], ['host' => 'api.example.com']],
        'jobs' => ['jobs', 'job_attempt', ['class' => 'App\Jobs\Charge', 'queue' => 'default'], ['job' => 'App\Jobs\Charge', 'queue' => 'default']],
        'exceptions' => ['exceptions', 'exception', ['class' => 'LogicException', 'file' => 'app/Cart.php', 'line' => 88], ['exception' => 'LogicException', 'location' => 'app/Cart.php:88']],
        'commands' => ['commands', 'command', ['name' => 'orders:export'], ['command' => 'orders:export']],
        'scheduled tasks' => ['scheduled-tasks', 'scheduled_task', ['name' => 'orders:export', 'expression' => '0 3 * * *'], ['task' => 'orders:export', 'schedule' => '0 3 * * *']],
        'mail' => ['mail', 'mail', ['class' => 'App\Mail\Receipt'], ['mailable' => 'App\Mail\Receipt']],
        'notifications' => ['notifications', 'notification', ['class' => 'App\Notifications\Paid', 'channel' => 'slack'], ['notification' => 'App\Notifications\Paid', 'channel' => 'slack']],
        // The chart has reads only.
        'cache' => ['cache', 'cache_event', ['key' => 'cart:1', 'event' => 'hit'], ['key' => 'cart:1']],
    ];
}

dataset('group pages', groupPages());

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->url = fn (string $page, string $rest = ''): string => "/environments/{$this->environment->uuid}/{$page}{$rest}";
    // Stores events of one group, each so many hours old, and gives the hash of the group.
    $this->store = function (string $type, array $record, array $hours): string {
        storeRecords($this->environment, array_map(fn (int $hour): string => eventRecord($type, [
            ...$record, 'timestamp' => (int) now()->subHours($hour)->getPreciseTimestamp(6),
        ]), $hours));
        $source = str_replace('job_attempt', 'job', $type);

        return $this->clickHouseRows(
            "SELECT DISTINCT toString(group_hash) AS hash FROM event_rollups WHERE environment_uuid = '{$this->environment->uuid}' AND source = '{$source}'",
        )[0]['hash'];
    };
    $this->partial = fn (string $url, string $component, string $only) => $this->get($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => $only,
    ]);
});

it('opens at once, and loads its figures afterwards', function (string $page, string $type, array $record, array $name): void {
    $group = ($this->store)($type, $record, [1, 2, 30]);
    $url = ($this->url)($page, "/{$group}");

    $this->actingAs($this->user)->get($url)->assertOk()->assertInertia(
        fn (AssertableInertia $inertia): AssertableInertia => $inertia
            ->component('Events/Group')
            ->where('team.id', $this->environment->team->id)
            ->where('environment.uuid', $this->environment->uuid)
            ->where('type', $page)
            ->where('period', ['value' => '24H', 'width' => 3_600, 'now' => now()->getTimestamp()])
            ->where('periods', ['1H', '24H', '7D', '14D', '30D'])
            ->where('query', ['sort' => 'time', 'descending' => true, 'open' => null])
            ->missing('group')->missing('summary')->missing('chart')->missing('table'),
    );

    $props = eventPage($this->user, $url);

    expect($props['group'])->toBe($name)
        ->and($props['summary'])->toMatchArray(['events' => 2])
        ->and(array_sum(array_map(array_sum(...), $props['chart']['series'])))->toBe(2)
        ->and($props['table'])->toMatchArray(['total' => 2, 'page' => 1, 'last_page' => 1, 'per_page' => 50])
        ->and(array_column($props['table']['rows'], 'time'))
        ->toBe(array_map(fn (int $hour): string => now()->subHours($hour)->format('Y-m-d\TH:i:s.u\Z'), [1, 2]));
})->with('group pages');

it('opens the same view from a shared address', function (string $page): void {
    $props = eventPage($this->user, ($this->url)($page, '/'.md5('1').'?period=7D&sort=duration&direction=asc&page=2'));

    expect($props['period']['value'])->toBe('7D')
        ->and($props['chart']['starts'])->toHaveCount(28)
        // Exceptions and cache events have no duration, so for them this is not a column to sort by.
        ->and($props['query'])->toBe(in_array($page, ['exceptions', 'cache'], true)
            ? ['sort' => 'time', 'descending' => true, 'open' => null]
            : ['sort' => 'duration', 'descending' => false, 'open' => null]);
})->with('group pages');

it('shows the default for whatever it cannot use', function (string $query): void {
    $props = eventPage($this->user, ($this->url)('requests', '/'.md5('1').$query));

    expect($props['period']['value'])->toBe('24H')
        ->and($props['query'])->toBe(['sort' => 'time', 'descending' => true, 'open' => null])
        ->and($props['table']['page'])->toBe(1);
})->with([
    'unknown' => '?period=2Y&sort=status&direction=asc&page=x',
    'lists' => '?period[]=7D&sort[]=duration&direction[]=asc&page[]=2',
    'bytes that are no text' => '?period=%FF&sort=%FF&page=%FF',
]);

it('has no page for what is not a hash', function (string $group): void {
    $this->actingAs($this->user)->get(($this->url)('requests', "/{$group}"))->assertNotFound();
})->with([str_repeat('a', 31), str_repeat('a', 33), str_repeat('A', 32), str_repeat('g', 32), str_repeat('a', 31).'%0A']);

it('knows nothing of a group of which nothing is stored', function (string $page): void {
    expect(eventPage($this->user, ($this->url)($page, '/'.md5('1'))))->toMatchArray([
        'group' => null, 'table' => ['rows' => [], 'total' => 0, 'page' => 1, 'last_page' => 1, 'per_page' => 50],
    ]);
})->with('group pages');

it('keeps its name in a period without events', function (string $page, string $type, array $record, array $name): void {
    $group = ($this->store)($type, $record, [30]);

    $props = eventPage($this->user, ($this->url)($page, "/{$group}?period=1H"));

    expect($props['group'])->toBe($name)->and($props['summary']['events'])->toBe(0);
})->with('group pages');

it('says that there are no figures when ClickHouse is unreachable, after asking once', function (string $page): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);
    Exceptions::fake();

    $props = eventPage($this->user, ($this->url)($page, '/'.md5('1')));

    expect(array_intersect_key($props, ['group' => 0, 'summary' => 0, 'chart' => 0, 'table' => 0]))
        ->toBe(['group' => null, 'summary' => null, 'chart' => null, 'table' => null]);
    Exceptions::assertReported(ClickHouseException::class);
    Exceptions::assertReportedCount(1);
})->with('group pages');

it('refuses a non-member, also when only the figures are asked for', function (string $page): void {
    $this->actingAs(User::factory()->create());
    $url = ($this->url)($page, '/'.md5('1'));

    $this->get($url)->assertForbidden();
    ($this->partial)($url, 'Events/Group', 'group,summary,chart,table')->assertForbidden();
})->with('group pages');

describe('what ran events, and what they ran', function (): void {
    it('says what ran the events of a group, apart from its figures', function (string $page, string $type, array $record): void {
        $group = ($this->store)($type, [...$record, 'execution_type' => 'command', 'execution_name' => 'orders:export'], [1, 2, 30]);

        $props = eventPage($this->user, ($this->url)($page, "/{$group}"), 'work');

        expect($props)->not->toHaveKey('summary')
            ->and($props['callers']['total'])->toBe(1)
            ->and($props['callers']['rows'][0])->toMatchArray(['type' => 'command', 'name' => 'orders:export', 'group' => null, 'total' => 2])
            ->and(eventPage($this->user, ($this->url)($page, "/{$group}")))->not->toHaveKey('callers');
    })->with(fn (): array => array_intersect_key(groupPages(), array_flip(['queries', 'outgoing requests', 'exceptions', 'mail', 'notifications', 'cache'])));

    it('says of older events that it is not recorded', function (): void {
        $group = ($this->store)('mail', ['class' => 'App\Mail\Receipt', 'execution_type' => null, 'execution_name' => null], [1]);

        expect(eventPage($this->user, ($this->url)('mail', "/{$group}"), 'work')['callers']['rows'][0])
            ->toMatchArray(['type' => null, 'name' => '', 'group' => null, 'total' => 1]);
    });

    it('says what a group ran', function (string $page, string $type, array $record, string $executionType, string $executionName): void {
        $group = ($this->store)($type, $record, [1]);
        $ran = ['execution_type' => $executionType, 'execution_name' => $executionName, 'timestamp' => (int) now()->getPreciseTimestamp(6), 'duration' => 9];
        storeRecords($this->environment, [
            eventRecord('query', [...$ran, 'sql' => 'select 1', 'connection' => 'pgsql']),
            eventRecord('outgoing_request', [...$ran, 'host' => 'api.example.com']),
        ]);

        $props = eventPage($this->user, ($this->url)($page, "/{$group}"), 'work');

        expect($props)->not->toHaveKey('callers')
            ->and($props['queries']['total'])->toBe(1)
            ->and($props['queries']['rows'][0])->toMatchArray(['label' => 'select 1', 'detail' => 'pgsql', 'total' => 1, 'total_time' => 9, 'average' => 9])
            ->and($props['outgoing_requests']['rows'][0])->toMatchArray(['label' => 'api.example.com', 'total' => 1]);
    })->with([
        'a route' => ['requests', 'request', ['domain' => '', 'path' => '/checkout', 'method' => 'POST'], 'request', 'POST /checkout'],
        'a job' => ['jobs', 'job_attempt', ['class' => 'App\Jobs\Charge', 'queue' => 'default'], 'job', 'App\Jobs\Charge'],
        'a command' => ['commands', 'command', ['name' => 'orders:export'], 'command', 'orders:export'],
        'a task' => ['scheduled-tasks', 'scheduled_task', ['name' => 'orders:export', 'expression' => '0 3 * * *'], 'scheduled_task', 'orders:export'],
    ]);

    it('is unavailable without ClickHouse, after asking once, and refused to a non-member', function (string $page, array $parts): void {
        config(['laradar.clickhouse.port' => 1]);
        app()->forgetInstance(ClickHouse::class);
        Exceptions::fake();
        $url = ($this->url)($page, '/'.md5('1'));

        expect(array_intersect_key(eventPage($this->user, $url, 'work'), array_flip($parts)))->toBe(array_fill_keys($parts, null));
        Exceptions::assertReportedCount(1);

        $this->flushSession();
        $this->actingAs(User::factory()->create());
        ($this->partial)($url, 'Events/Group', implode(',', $parts))->assertForbidden();
    })->with([['queries', ['callers']], ['commands', ['queries', 'outgoing_requests']]]);
});

describe('the stack trace of an exception', function (): void {
    beforeEach(function (): void {
        $this->frames = [['file' => 'app/Cart.php', 'line' => 88, 'class' => 'App\Cart', 'function' => 'total']];
        $this->group = ($this->store)('exception', ['class' => 'LogicException', 'message' => "No total\nfor this cart", 'frames' => $this->frames, 'execution_id' => (string) Str::uuid7(now())], [1]);
        $this->page = ($this->url)('exceptions', "/{$this->group}");
    });

    it('opens by the id that its line has', function (): void {
        $row = eventPage($this->user, $this->page)['table']['rows'][0];

        expect($row)->not->toHaveKey('frames')
            ->and($row['open'])->toBe($row['execution']['id'].'.'.(int) now()->subHour()->getPreciseTimestamp(6));

        $props = eventPage($this->user, "{$this->page}?open={$row['open']}", 'opened');
        expect($props['query']['open'])->toBe($row['open'])
            ->and($props['opened'])->toBe(['id' => $row['open'], 'message' => "No total\nfor this cart", 'frames' => $this->frames]);

        $this->flushSession();
        $this->actingAs(User::factory()->create());
        ($this->partial)("{$this->page}?open={$row['open']}", 'Events/Group', 'opened,query')->assertForbidden();
    });

    it('is empty when none was recorded, and for an exception that is not there', function (): void {
        $id = Str::uuid7(now()).'.1798600000000000';

        expect(eventPage($this->user, "{$this->page}?open={$id}", 'opened')['opened'])->toBe(['id' => $id, 'message' => null, 'frames' => []]);
    });

    it('is unavailable without ClickHouse', function (): void {
        config(['laradar.clickhouse.port' => 1]);
        app()->forgetInstance(ClickHouse::class);
        Exceptions::fake();

        expect(eventPage($this->user, $this->page.'?open='.Str::uuid7(now()).'.1', 'opened')['opened'])->toBeNull();
        Exceptions::assertReportedCount(1);
    });

    it('ignores what is no such id', function (string $open): void {
        $this->actingAs($this->user)->get("{$this->page}?open={$open}")->assertOk()->assertInertia(
            fn (AssertableInertia $inertia): AssertableInertia => $inertia->where('query.open', null)->missing('opened'),
        );
        expect($this->actingAs($this->user)->get("{$this->page}?open={$open}")->viewData('page')['deferredProps'])->not->toHaveKey('opened');
    })->with([
        'a hash' => md5('1').'.1798600000000000',
        'no time' => '01a2c14b-f42b-7c31-9e0b-5d2f7a4486c1',
        'a time below 0' => '01a2c14b-f42b-7c31-9e0b-5d2f7a4486c1.-1',
        'too many digits' => '01a2c14b-f42b-7c31-9e0b-5d2f7a4486c1.17986000000000001',
        'more after it' => '01a2c14b-f42b-7c31-9e0b-5d2f7a4486c1.1%0Ax',
    ]);

    it('does not open on the page of another type', function (): void {
        $page = $this->actingAs($this->user)->get(($this->url)('queries', '/'.md5('1').'?open='.Str::uuid7(now()).'.1'))->viewData('page');

        expect($page['props']['query']['open'])->toBeNull()->and($page['deferredProps'])->not->toHaveKey('opened');
    });
});

describe('an open row', function (): void {
    beforeEach(function (): void {
        // What the page of all groups sends for its open row, which the browser asks for by itself.
        $this->opened = function (string $page, string $group): ?array {
            $props = [];

            $this->actingAs($this->user)->get(($this->url)($page, "?open={$group}"))->assertOk()->assertInertia(
                function (AssertableInertia $inertia) use (&$props, $group): void {
                    $inertia->where('query.open', $group)->missing('opened')->loadDeferredProps(
                        'opened',
                        function (AssertableInertia $inertia) use (&$props): void {
                            $props = $inertia->missing('summary')->missing('table')->toArray()['props'];
                        },
                    );
                },
            );

            return $props['opened'];
        };
    });

    it('has the chart, the number and the latest events of its group', function (string $page, string $type, array $record): void {
        $group = ($this->store)($type, $record, [0, 1, 2, 3, 4, 5, 6, 30]);
        $opened = ($this->opened)($page, $group);

        expect(array_keys($opened))->toBe(['id', 'chart', 'rows', 'total'])
            ->and($opened['id'])->toBe($group)
            ->and($opened['total'])->toBe(7)
            ->and($opened['chart']['starts'])->toHaveCount(24)
            ->and(array_sum(array_map(array_sum(...), $opened['chart']['series'])))->toBe(7)
            ->and(array_column($opened['rows'], 'time'))
            ->toBe(array_map(fn (int $hour): string => now()->subHours($hour)->format('Y-m-d\TH:i:s.u\Z'), range(0, 5)));
    })->with('group pages');

    it('has nothing for a hash without events', function (string $page): void {
        expect(($this->opened)($page, md5('1')))->toMatchArray(['rows' => [], 'total' => 0]);
    })->with('group pages');

    it('is unavailable without ClickHouse, and the page still opens', function (string $page): void {
        config(['laradar.clickhouse.port' => 1]);
        app()->forgetInstance(ClickHouse::class);
        Exceptions::fake();

        expect(($this->opened)($page, md5('1')))->toBeNull();
        Exceptions::assertReportedCount(1);
    })->with('group pages');

    it('is asked for alone, and by a member only', function (string $page, string $type, array $record): void {
        $group = ($this->store)($type, $record, [1]);
        $component = [
            'requests' => 'Requests', 'queries' => 'Queries', 'outgoing-requests' => 'OutgoingRequests', 'jobs' => 'Jobs',
            'exceptions' => 'Exceptions', 'commands' => 'Commands', 'scheduled-tasks' => 'ScheduledTasks', 'mail' => 'Mail',
            'notifications' => 'Notifications', 'cache' => 'Cache',
        ][$page];

        $this->actingAs($this->user);
        $props = ($this->partial)(($this->url)($page, "?open={$group}"), "Events/{$component}", 'opened,query')->assertOk()->json('props');
        expect($props)->toHaveKeys(['opened', 'query'])->not->toHaveKeys(['summary'])->and($props['opened']['total'])->toBe(1);

        // Closing it asks for the same, and reads nothing.
        $props = ($this->partial)(($this->url)($page), "Events/{$component}", 'opened,query')->assertOk()->json('props');
        expect($props)->not->toHaveKey('opened')->and($props['query']['open'])->toBeNull();

        $this->flushSession();
        $this->actingAs(User::factory()->create());
        ($this->partial)(($this->url)($page, "?open={$group}"), "Events/{$component}", 'opened,query')->assertForbidden();
    })->with('group pages');
});
