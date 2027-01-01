<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\Definitions\UserDefinition;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->user = User::factory()->create(['name' => 'Signed In', 'email' => 'signed.in@example.com']);
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->url = fn (string $id, string $query = ''): string => "/environments/{$this->environment->uuid}/users/".UserDefinition::hashOf($id).$query;
    $this->event = fn (string $type, int $minutesAgo, array $changes = []): string => eventRecord($type, [
        'user' => '1207', 'timestamp' => (int) now()->subMinutes($minutesAgo)->getPreciseTimestamp(6), ...$changes,
    ]);
    $this->person = eventRecord('user', ['id' => '1207', 'name' => 'Zoë Müller', 'username' => 'zoe@example.com']);
    $this->partial = fn (string $url, string $component, string $only) => $this->get($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => $only,
    ]);
    $this->time = fn (int $minutesAgo): string => now()->subMinutes($minutesAgo)->format('Y-m-d\TH:i:s.u\Z');
    $this->withoutClickHouse = function (): void {
        config(['laradar.clickhouse.port' => 1]);
        app()->forgetInstance(ClickHouse::class);
        Exceptions::fake();
    };
});

const USER_PROPS = ['person', 'summary', 'chart', 'table'];

const USER_TABS = ['requests' => '', 'exceptions' => '?list=exceptions'];

describe('the page of one user', function (): void {
    it('opens at once, and loads its figures afterwards', function (): void {
        $id = (string) Str::uuid7(now());
        storeRecords($this->environment, [
            $this->person,
            ($this->event)('request', 1, ['method' => 'POST', 'domain' => '', 'path' => '/checkout', 'status' => 500, 'duration' => 1_200, 'execution_id' => $id]),
            ($this->event)('request', 2, ['method' => 'GET', 'domain' => '', 'path' => '/', 'status' => 200, 'duration' => 900, 'execution_id' => (string) Str::uuid7(now()->subDays(93))]),
            ($this->event)('request', 3, ['user' => '1301']),
            ($this->event)('request', 30 * 60),
            ($this->event)('exception', 1, ['class' => 'LogicException', 'message' => 'No stock', 'handled' => false, 'execution_id' => $id]),
        ]);

        $this->actingAs($this->user)->get(($this->url)('1207'))->assertOk()->assertInertia(
            fn (AssertableInertia $inertia): AssertableInertia => $inertia
                ->component('Events/User')
                ->where('team.id', $this->environment->team->id)
                ->where('environment.uuid', $this->environment->uuid)
                ->where('period', ['value' => '24H', 'width' => 3_600, 'now' => now()->getTimestamp()])
                ->where('periods', ['1H', '24H', '7D', '14D', '30D'])
                ->where('query', ['sort' => 'time', 'descending' => true, 'list' => 'requests'])
                ->where('user', ['name' => 'Signed In', 'email' => 'signed.in@example.com'])
                ->missing('person')->missing('summary')->missing('chart')->missing('table'),
        );

        $props = eventPage($this->user, ($this->url)('1207'));

        expect($props['person'])->toBe(['id' => '1207', 'name' => 'Zoë Müller', 'username' => 'zoe@example.com'])
            ->and($props['user'])->toBe(['name' => 'Signed In', 'email' => 'signed.in@example.com'])
            ->and($props['summary'])->toBe(['events' => 3, 'requests' => 2, 'exceptions' => 1])
            ->and(array_keys($props['chart']['series']))->toBe(['requests'])
            ->and($props['chart']['starts'])->toHaveCount(24)
            ->and(array_sum($props['chart']['series']['requests']))->toBe(2)
            ->and($props['table'])->toBe([
                'rows' => [
                    ['time' => ($this->time)(1), 'label' => 'POST /checkout', 'message' => '', 'outcome' => 500, 'duration' => 1_200, 'execution' => ['id' => $id]],
                    ['time' => ($this->time)(2), 'label' => 'GET /', 'message' => '', 'outcome' => 200, 'duration' => 900, 'execution' => null],
                ],
                'total' => 2, 'page' => 1, 'last_page' => 1, 'per_page' => 50,
            ])
            ->and($props)->not->toHaveKey('exceptions');

        $inExceptions = eventPage($this->user, ($this->url)('1207', '?list=exceptions'));

        expect($inExceptions['query']['list'])->toBe('exceptions')
            ->and($inExceptions['summary'])->toBe($props['summary'])
            ->and($inExceptions['chart'])->toBe($props['chart'])
            ->and($inExceptions['table'])->toBe([
                'rows' => [
                    ['time' => ($this->time)(1), 'label' => 'LogicException', 'message' => 'No stock', 'outcome' => 'unhandled', 'duration' => null, 'execution' => ['id' => $id]],
                ],
                'total' => 1, 'page' => 1, 'last_page' => 1, 'per_page' => 50,
            ]);
    });

    it('turns the pages of the list in the chosen tab, and reads no other', function (): void {
        storeRecords($this->environment, [
            ...array_map(fn (int $minute): string => ($this->event)('request', $minute), range(1, 51)),
            ...array_map(fn (int $minute): string => ($this->event)('exception', $minute), range(1, 102)),
        ]);
        $shown = function (string $query): array {
            $props = eventPage($this->user, ($this->url)('1207', $query));
            expect($props['summary'])->toBe(['events' => 153, 'requests' => 51, 'exceptions' => 102]);

            return [$props['query']['list'], $props['table']['total'], $props['table']['page'], count($props['table']['rows'])];
        };

        expect($shown(''))->toBe(['requests', 51, 1, 50])
            ->and($shown('?page=2'))->toBe(['requests', 51, 2, 1])
            ->and($shown('?list=exceptions'))->toBe(['exceptions', 102, 1, 50])
            ->and($shown('?list=exceptions&page=3'))->toBe(['exceptions', 102, 3, 2])
            // Past the last, and unusable.
            ->and($shown('?page=3'))->toBe(['requests', 51, 1, 50])
            ->and($shown('?list=exceptions&page=4'))->toBe(['exceptions', 102, 1, 50])
            ->and($shown('?page[]=2'))->toBe(['requests', 51, 1, 50])
            ->and($shown('?page=%FF'))->toBe(['requests', 51, 1, 50]);

        $this->actingAs($this->user);
        $props = ($this->partial)(($this->url)('1207', '?list=exceptions&page=2'), 'Events/User', 'table,query')->assertOk()->json('props');
        expect($props['table']['page'])->toBe(2)
            ->and($props['query']['list'])->toBe('exceptions')
            ->and(array_intersect(['person', 'summary', 'chart'], array_keys($props)))->toBe([]);
    });

    it('lists the requests for any other value', function (string $query): void {
        expect(eventPage($this->user, ($this->url)('1207', $query))['query']['list'])->toBe('requests');
    })->with(['?list=EXCEPTIONS', '?list=x', '?list[]=exceptions', '?list=%FF', '?exceptions_page=2']);

    it('covers the period of its address, and has one order', function (): void {
        $props = eventPage($this->user, ($this->url)('1207', '?period=7D&sort=duration&direction=asc&search=x'));

        expect($props['period']['value'])->toBe('7D')
            ->and($props['chart']['starts'])->toHaveCount(28)
            ->and($props['query'])->toBe(['sort' => 'time', 'descending' => true, 'list' => 'requests']);
    });

    it('keeps the name in a period without events', function (): void {
        storeRecords($this->environment, [$this->person, ($this->event)('request', 90)]);

        $props = eventPage($this->user, ($this->url)('1207', '?period=1H'));

        expect($props['person']['name'])->toBe('Zoë Müller')
            ->and($props['summary'])->toBe(['events' => 0, 'requests' => 0, 'exceptions' => 0])
            ->and($props['table']['rows'])->toBe([]);
    });

    it('knows nothing of a user of whom nothing is stored, or only in another environment', function (string $query): void {
        storeRecords(Environment::factory()->create(), [$this->person, ($this->event)('request', 1), ($this->event)('exception', 1)]);
        $none = ['rows' => [], 'total' => 0, 'page' => 1, 'last_page' => 1, 'per_page' => 50];

        foreach (['1207', 'nobody'] as $id) {
            $props = eventPage($this->user, ($this->url)($id, $query));

            expect($props['person'])->toBeNull()
                ->and($props['summary'])->toBe(['events' => 0, 'requests' => 0, 'exceptions' => 0])
                ->and(array_sum($props['chart']['series']['requests']))->toBe(0)
                ->and($props['table'])->toBe($none);
        }
    })->with(USER_TABS);

    it('has no page for what is not a hash', function (string $group): void {
        $this->actingAs($this->user)->get("/environments/{$this->environment->uuid}/users/{$group}")->assertNotFound();
    })->with(['1207', str_repeat('a', 31), str_repeat('a', 33), str_repeat('A', 32), str_repeat('g', 32), str_repeat('a', 31).'%0A']);

    it('says that there are no figures when ClickHouse is unreachable, after asking once', function (string $query): void {
        ($this->withoutClickHouse)();

        $props = eventPage($this->user, ($this->url)('1207', $query));

        expect(array_intersect_key($props, array_flip(USER_PROPS)))->toBe(array_fill_keys(USER_PROPS, null));
        Exceptions::assertReported(ClickHouseException::class);
        Exceptions::assertReportedCount(1);
    })->with(USER_TABS);

    it('refuses a non-member, also when only its figures are asked for', function (string $query): void {
        $this->actingAs(User::factory()->create());

        $this->get(($this->url)('1207', $query))->assertForbidden();
        ($this->partial)(($this->url)('1207', $query), 'Events/User', implode(',', USER_PROPS))->assertForbidden();
    })->with(USER_TABS);
});

describe('the open row of a user', function (): void {
    beforeEach(function (): void {
        $this->users = fn (string $id): string => "/environments/{$this->environment->uuid}/users?open=".UserDefinition::hashOf($id);
    });

    it('shows the latest requests and exceptions together', function (): void {
        storeRecords($this->environment, [
            $this->person,
            ...array_map(fn (int $minute): string => ($this->event)('request', $minute, ['method' => 'GET', 'domain' => '', 'path' => "/{$minute}"]), [1, 3, 5, 8]),
            ...array_map(fn (int $minute): string => ($this->event)('exception', $minute, ['class' => "Exception{$minute}"]), [2, 4, 6, 7]),
            ($this->event)('request', 1, ['user' => '1301']),
            ($this->event)('request', 30 * 60),
        ]);

        $props = eventPage($this->user, ($this->users)('1207'), 'opened');

        expect(array_keys($props['opened']))->toBe(['id', 'chart', 'rows', 'total'])
            ->and($props['opened']['id'])->toBe(md5('1207'))
            ->and($props['query']['open'])->toBe(md5('1207'))
            ->and(array_column($props['opened']['rows'], 'label'))->toBe(['GET /1', 'Exception2', 'GET /3', 'Exception4', 'GET /5', 'Exception6'])
            ->and($props['opened']['total'])->toBe(8)
            ->and(array_keys($props['opened']['chart']['series']))->toBe(['requests'])
            ->and(array_sum($props['opened']['chart']['series']['requests']))->toBe(4);
    });

    it('is empty for a user of whom this environment has nothing', function (): void {
        storeRecords(Environment::factory()->create(), [$this->person, ($this->event)('request', 1)]);

        $opened = eventPage($this->user, ($this->users)('1207'), 'opened')['opened'];

        expect($opened)->toMatchArray(['id' => md5('1207'), 'rows' => [], 'total' => 0])
            ->and(array_sum($opened['chart']['series']['requests']))->toBe(0);
    });

    it('is unavailable without ClickHouse', function (): void {
        ($this->withoutClickHouse)();

        expect(eventPage($this->user, ($this->users)('1207'), 'opened'))->toHaveKey('opened', null);
    });

    it('is refused to a non-member', function (): void {
        $this->actingAs(User::factory()->create());

        ($this->partial)(($this->users)('1207'), 'Events/Users', 'opened')->assertForbidden();
    });
});

it('is where the user of a stored request, exception and execution leads', function (): void {
    // An id that could not stand in an address itself.
    $user = 'zoë/müller@example.com';
    $id = (string) Str::uuid7(now());
    storeRecords($this->environment, [
        ($this->event)('request', 1, ['user' => $user, 'execution_id' => $id]),
        ($this->event)('exception', 1, ['user' => $user, 'execution_id' => $id]),
    ]);
    $environment = "/environments/{$this->environment->uuid}";
    $execution = eventPage($this->user, "{$environment}/executions/{$id}");
    $hashes = [$execution['execution']['user_group']];

    foreach (['requests', 'exceptions'] as $type) {
        $group = eventPage($this->user, "{$environment}/{$type}")['table']['rows'][0]['id'];
        $hashes[] = eventPage($this->user, "{$environment}/{$type}/{$group}")['table']['rows'][0]['user_group'];
        $hashes[] = eventPage($this->user, "{$environment}/{$type}?open={$group}", 'opened')['opened']['rows'][0]['user_group'];
    }

    expect(array_unique($hashes))->toHaveCount(1);

    $props = eventPage($this->user, "{$environment}/users/{$hashes[0]}");

    expect($props['person'])->toMatchArray(['id' => $user, 'name' => $user])
        ->and($props['summary'])->toBe(['events' => 2, 'requests' => 1, 'exceptions' => 1])
        ->and($props['table']['rows'][0]['execution'])->toBe(['id' => $id]);
});
