<?php

declare(strict_types=1);

use App\Actions\Events\ListEventGroupsAction;
use App\DTOs\Events\TableQueryDto;
use App\Enums\Period;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\Definitions\CacheDefinition;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\ExceptionDefinition;
use App\Services\ClickHouse\Definitions\JobDefinition;
use App\Services\ClickHouse\Definitions\OutgoingRequestDefinition;
use App\Services\ClickHouse\Definitions\QueryDefinition;
use App\Services\ClickHouse\Definitions\RequestDefinition;
use App\Services\ClickHouse\Definitions\ScheduledTaskDefinition;
use App\Services\ClickHouse\EventScope;

beforeEach(function (): void {
    // In the middle of a minute, an hour and a day, so that no row falls outside a window by chance.
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();

    $this->store = fn (array $tables, array $counts) => storeEventGroups(
        $this->environment->uuid, $tables, $counts, fn (): DateTimeInterface => now(),
    );

    $this->list = fn (EventDefinition $definition, array $query = [], Period $period = Period::Day): array => app(ListEventGroupsAction::class)(
        EventScope::forEnvironment($this->environment),
        $definition,
        new TableQueryDto(...[
            'window' => $period->window(30), 'search' => '', 'sort' => $definition->defaultSort(), 'descending' => true,
            'page' => 1, ...$query,
        ]),
    );

    // The rows of every page, in order.
    $this->listAll = function (EventDefinition $definition, array $query): array {
        $rows = [];

        foreach (range(1, 3) as $page) {
            $result = ($this->list)($definition, [...$query, 'page' => $page]);
            expect($result['page'])->toBe($page)->and($result['total'])->toBe(60);
            $rows = [...$rows, ...$result['rows']];
        }

        return $rows;
    };
});

it('sorts by every column in both directions, and shows each group once', function (EventDefinition $definition, array $tables): void {
    // Many groups have the same number of events, so only the tie-break keeps the pages apart.
    ($this->store)($tables, array_combine(range(1, 60), array_map(fn (int $group): int => 1 + $group % 4, range(1, 60))));

    foreach ($definition->sorts() as $sort) {
        foreach ([true, false] as $descending) {
            $rows = ($this->listAll)($definition, ['sort' => $sort, 'descending' => $descending]);
            $values = array_column($rows, $sort);
            $known = array_values(array_filter($values, fn (mixed $value): bool => $value !== null));

            $expected = $known;
            usort($expected, fn (mixed $a, mixed $b): int => is_string($a) ? strcmp($a, $b) : $a <=> $b);

            expect(array_unique(array_column($rows, 'group_hash')))->toHaveCount(60)
                ->and($known)->toBe($descending ? array_reverse($expected) : $expected, "{$sort} is out of order")
                ->and(array_slice($values, 0, count($known)))->toBe($known, "{$sort} has unknown values before known ones");
        }
    }
})->with('grouped event definitions');

it('finds a group that only a later page shows', function (EventDefinition $definition, array $tables): void {
    // The more events a group has, the earlier it is listed by default.
    ($this->store)($tables, array_fill_keys(range(100, 158), 14) + [777 => 7]);

    $third = ($this->list)($definition, ['page' => 3]);
    $found = ($this->list)($definition, ['search' => '777']);

    expect(end($third['rows'])['group_hash'])->toBe(md5('777'))
        ->and($third['rows'])->toHaveCount(10)
        ->and($found)->toBe(['rows' => [end($third['rows'])], 'total' => 1, 'page' => 1]);
})->with('grouped event definitions');

it('takes every character of a search for itself', function (string $search, array $found): void {
    $keys = ['100%', '100 b', 'a_b', 'back\\slash', "it's", 'ÉCOLE', '{search:String}'];
    ($this->store)(
        ['cache_events' => fn (int $group): array => ['event' => 'hit', 'key' => $keys[$group]]],
        array_fill(0, count($keys), 1),
    );

    $result = ($this->list)(new CacheDefinition, ['search' => $search, 'sort' => 'key', 'descending' => false]);

    expect(array_column($result['rows'], 'key'))->toBe($found);
})->with([
    ['%', ['100%']],
    ['_', ['a_b']],
    ['\\', ['back\\slash']],
    ["'", ["it's"]],
    ['B', ['100 b', 'a_b', 'back\\slash']],
    ['école', ['ÉCOLE']],
    ['{search', ['{search:String}']],
    ["' OR 1 = 1 --", []],
]);

it('shows the first page when the one asked for is past the end', function (): void {
    ($this->store)(eventDefinitions()['cache'][1], [1 => 1, 2 => 1]);

    $result = ($this->list)(new CacheDefinition, ['page' => 1_000_000]);

    expect($result['page'])->toBe(1)->and($result['total'])->toBe(2)->and($result['rows'])->toHaveCount(2);
});

it('is empty without events', function (EventDefinition $definition): void {
    expect(($this->list)($definition, ['page' => 2]))->toBe(['rows' => [], 'total' => 0, 'page' => 1]);
})->with('grouped event definitions');

it('shows the same figures for the last hour as for the last day', function (Period $period): void {
    $rows = [[200, 10], [204, 20], [301, 30], [404, 40], [500, 50], [99, 60]];
    ($this->store)(['request_events' => fn (int $group, int $number): array => [
        'method' => 'GET', 'domain' => 'api.example.com', 'path' => '/orders',
        'status' => $rows[$number][0], 'duration' => $rows[$number][1],
    ]], [1 => 6]);
    ($this->store)(['query_events' => fn (int $group, int $number): array => [
        'sql' => 'select 1', 'connection' => 'pgsql', 'duration' => 300,
    ]], [1 => 3]);

    expect(($this->list)(new RequestDefinition, period: $period)['rows'])->toBe([[
        'group_hash' => md5('1'),
        'method' => 'GET',
        'route' => 'api.example.com/orders',
        'success' => 3,
        'client_errors' => 1,
        'server_errors' => 1,
        'total' => 6,
        'average' => 35,
        'p95' => 60,
    ]])->and(($this->list)(new QueryDefinition, period: $period)['rows'])->toBe([[
        'group_hash' => md5('1'),
        'query' => 'select 1',
        'connection' => 'pgsql',
        'total' => 3,
        'total_time' => 900,
        'average' => 300,
        'p95' => 300,
    ]]);
})->with([Period::Hour, Period::Day]);

it('searches routes by method and path, but not by domain', function (string $search, int $found): void {
    ($this->store)(['request_events' => fn (): array => [
        'method' => 'GET', 'domain' => 'api.example.com', 'path' => '/orders', 'status' => 200,
    ]], [1 => 1]);

    expect(($this->list)(new RequestDefinition, ['search' => $search])['total'])->toBe($found);
})->with([['get', 1], ['ORDER', 1], ['example', 0]]);

it('counts failed calls apart, and in the total', function (): void {
    ($this->store)(['outgoing_request_events' => fn (int $group, int $number): array => [
        'host' => 'example.com', 'status' => [0, 0, 200, 700][$number],
    ]], [1 => 4]);

    expect(($this->list)(new OutgoingRequestDefinition)['rows'][0])->toMatchArray(['success' => 1, 'failed' => 2, 'total' => 4]);
});

it('has no hit rate for a key that was never read, and lists it last', function (): void {
    $events = [['write'], ['hit', 'hit', 'hit', 'miss'], ['miss', 'write_failed', 'delete_failed', 'delete']];

    foreach ($events as $group => $ofGroup) {
        ($this->store)(['cache_events' => fn (int $group, int $number): array => [
            'key' => "key:{$group}", 'event' => $ofGroup[$number],
        ]], [$group => count($ofGroup)]);
    }

    $sorted = fn (bool $descending): array => ($this->list)(new CacheDefinition, ['sort' => 'hit_rate', 'descending' => $descending])['rows'];

    expect(array_map(fn (array $row): array => array_slice($row, 1), $sorted(true)))->toEqual([
        ['key' => 'key:1', 'hits' => 3, 'misses' => 1, 'hit_rate' => 0.75, 'writes' => 0, 'deletes' => 0, 'failures' => 0],
        ['key' => 'key:2', 'hits' => 0, 'misses' => 1, 'hit_rate' => 0, 'writes' => 0, 'deletes' => 1, 'failures' => 2],
        ['key' => 'key:0', 'hits' => 0, 'misses' => 0, 'hit_rate' => null, 'writes' => 1, 'deletes' => 0, 'failures' => 0],
    ])->and(array_column($sorted(false), 'key'))->toBe(['key:2', 'key:1', 'key:0']);
});

it('shows the newest message of an exception, its users and whether any was unhandled', function (Period $period): void {
    storeEventGroups($this->environment->uuid, ['exception_events' => fn (int $group, int $number): array => [
        'class' => 'E', 'file' => 'app/A.php', 'line' => $group,
        'message' => ['a, the newest', 'z, older', 'y, oldest'][$number], 'user' => ['1', '1', ''][$number],
        'handled' => (int) ($group === 2 || $number > 0),
    ]], [1 => 3, 2 => 2], fn (int $number): DateTimeInterface => now()->toImmutable()->subMinutes($number));

    $shared = ['message' => 'a, the newest', 'users' => 1, 'last_seen' => now()->format('Y-m-d H:i:s.u')];

    expect(($this->list)(new ExceptionDefinition, period: $period)['rows'])->toEqual([
        ['group_hash' => md5('1'), 'exception' => 'E', 'location' => 'app/A.php:1', 'unhandled' => 1, 'total' => 3, ...$shared],
        ['group_hash' => md5('2'), 'exception' => 'E', 'location' => 'app/A.php:2', 'unhandled' => 0, 'total' => 2, ...$shared],
    ]);
})->with([Period::Hour, Period::Day]);

it('measures the attempts of a job, which has none while it is only queued', function (Period $period): void {
    storeJobs($this->environment->uuid, 1, 3, [1_000_000, 3_000_000]);
    storeJobs($this->environment->uuid, 2, 5, []);

    $none = ['released' => 0, 'failed' => 0];

    expect(($this->list)(new JobDefinition, ['sort' => 'average', 'descending' => false], $period)['rows'])->toEqual([
        [
            'group_hash' => md5('1'), 'job' => 'App\\Jobs\\J1', 'queue' => 'default', 'queued' => 3, 'processed' => 2, ...$none,
            'total' => 2, 'average' => 2_000_000, 'p95' => 3_000_000,
        ],
        [
            'group_hash' => md5('2'), 'job' => 'App\\Jobs\\J2', 'queue' => 'default', 'queued' => 5, 'processed' => 0, ...$none,
            'total' => 0, 'average' => null, 'p95' => null,
        ],
    ]);
})->with([Period::Hour, Period::Day]);

it('measures only the runs of a task that have a duration, and shows when it last ran', function (Period $period): void {
    storeTaskRuns($this->environment->uuid, 1, [['skipped', null], ['processed', null], ['processed', 1_000_000], ['failed', 3_000_000]]);
    storeTaskRuns($this->environment->uuid, 2, [['skipped', null]]);
    storeTaskRuns($this->environment->uuid, 3, [['failed', null]]);

    $rows = array_column(($this->list)(new ScheduledTaskDefinition, period: $period)['rows'], null, 'task');
    $figures = fn (int $group): array => array_slice($rows["orders:task-{$group}"], 2);

    expect($figures(1))->toEqual([
        'schedule' => '* * * * *', 'processed' => 2, 'skipped' => 1, 'failed' => 1, 'average' => 2_000_000,
        'last_run' => now()->subMinute()->format('Y-m-d H:i:s.u'),
    ])->and($figures(2))->toEqual([
        'schedule' => '* * * * *', 'processed' => 0, 'skipped' => 1, 'failed' => 0, 'average' => null, 'last_run' => null,
    ])->and($figures(3))->toEqual([
        'schedule' => '* * * * *', 'processed' => 0, 'skipped' => 0, 'failed' => 1, 'average' => null,
        'last_run' => now()->format('Y-m-d H:i:s.u'),
    ]);
})->with([Period::Hour, Period::Day]);

it('never sorts by anything that the definition does not list', function (string $sort): void {
    ($this->list)(new RequestDefinition, ['sort' => $sort]);
})->with(['duration_max', 'group_hash', 'total, sleep(3)', 'TOTAL', ''])->throws(InvalidArgumentException::class);

it('fails instead of returning nothing when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->list)(new RequestDefinition);
})->throws(ClickHouseException::class);
