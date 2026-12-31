<?php

declare(strict_types=1);

use App\Actions\Events\ListEventGroupsAction;
use App\Actions\Events\ListGroupEventsAction;
use App\Actions\Events\ListUserEventsAction;
use App\DTOs\Events\TableQueryDto;
use App\Enums\Period;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();
    $this->scope = EventScope::forEnvironment($this->environment);

    $this->list = fn (string $table, string $user = '7', Period $period = Period::Day, int $page = 1, int $perPage = 50): array => app(ListUserEventsAction::class)(
        $this->scope, $table, UserDefinition::hashOf($user), $user, $period->window(30), $page, $perPage,
    );
    $this->insert = fn (string $table, array $rows) => app(ClickHouse::class)->insert($table, array_map(fn (array $row): array => [
        'environment_uuid' => $this->environment->uuid,
        'group_hash' => md5('1'),
        'timestamp' => now()->format('Y-m-d H:i:s.u'),
        'user' => '7',
        ...$row,
    ], $rows), Str::uuid7().":{$table}");
    $this->ago = fn (int $seconds): string => now()->subSeconds($seconds)->format('Y-m-d H:i:s.u');
});

dataset('tables of a user', [ListUserEventsAction::REQUESTS, ListUserEventsAction::EXCEPTIONS]);

it('lists the requests of one user as they were stored, the newest first', function (Period $period): void {
    ($this->insert)('request_events', [
        ['timestamp' => ($this->ago)(3), 'method' => 'GET', 'domain' => '', 'path' => '/orders/{order}', 'status' => 200, 'duration' => 300, 'execution_id' => 'a'],
        ['timestamp' => ($this->ago)(1), 'method' => 'POST', 'domain' => 'api.example.com', 'path' => '/orders', 'status' => 500, 'duration' => 0, 'execution_id' => 'b', 'group_hash' => md5('2')],
        // Without a route.
        ['timestamp' => ($this->ago)(2), 'method' => 'GET', 'domain' => '', 'path' => '', 'status' => 404, 'duration' => 100, 'execution_id' => 'c'],
        ['timestamp' => ($this->ago)(0), 'user' => '8'],
        ['timestamp' => ($this->ago)(0), 'user' => ''],
    ]);
    ($this->insert)('exception_events', [['timestamp' => ($this->ago)(0)]]);

    expect(($this->list)(ListUserEventsAction::REQUESTS, period: $period))->toBe(['rows' => [
        ['time' => ($this->ago)(1), 'label' => 'POST api.example.com/orders', 'message' => '', 'outcome' => 500, 'duration' => 0, 'execution' => 'b'],
        ['time' => ($this->ago)(2), 'label' => 'GET', 'message' => '', 'outcome' => 404, 'duration' => 100, 'execution' => 'c'],
        ['time' => ($this->ago)(3), 'label' => 'GET /orders/{order}', 'message' => '', 'outcome' => 200, 'duration' => 300, 'execution' => 'a'],
    ], 'total' => 3, 'page' => 1, 'last_page' => 1]);
})->with([Period::Hour, Period::Day]);

it('lists the exceptions of one user as they were stored, the newest first', function (Period $period): void {
    ($this->insert)('exception_events', [
        ['timestamp' => ($this->ago)(2), 'class' => 'App\\OutOfStock', 'message' => "No\nstock", 'handled' => 1, 'execution_id' => 'a'],
        ['timestamp' => ($this->ago)(1), 'class' => 'ErrorException', 'message' => '', 'handled' => 0, 'execution_id' => 'b', 'group_hash' => md5('2')],
        ['timestamp' => ($this->ago)(0), 'user' => '8'],
        ['timestamp' => ($this->ago)(0), 'user' => ''],
    ]);
    ($this->insert)('request_events', [['timestamp' => ($this->ago)(0)]]);

    expect(($this->list)(ListUserEventsAction::EXCEPTIONS, period: $period))->toBe(['rows' => [
        ['time' => ($this->ago)(1), 'label' => 'ErrorException', 'message' => '', 'outcome' => 'unhandled', 'duration' => null, 'execution' => 'b'],
        ['time' => ($this->ago)(2), 'label' => 'App\\OutOfStock', 'message' => "No\nstock", 'outcome' => 'handled', 'duration' => null, 'execution' => 'a'],
    ], 'total' => 2, 'page' => 1, 'last_page' => 1]);
})->with([Period::Hour, Period::Day]);

it('counts exactly the events of the period, as the page of all users does', function (string $table, Period $period): void {
    $window = $period->window(30);
    ($this->insert)($table, array_map(
        fn (int $time): array => ['timestamp' => gmdate('Y-m-d H:i:s', $time)],
        [$window->start, $window->start, $window->end() - 1, $window->start - 1, $window->end()],
    ));

    $list = ($this->list)($table, period: $period);
    [$user] = app(ListEventGroupsAction::class)(
        $this->scope, new UserDefinition, new TableQueryDto($window, search: '', sort: 'total', descending: true, page: 1),
    )['rows'];

    expect($list['total'])->toBe(3)
        ->and($list['rows'])->toHaveCount(3)
        ->and($user[$table === ListUserEventsAction::REQUESTS ? 'total' : 'exceptions'])->toBe(3);
})->with('tables of a user')->with([Period::Hour, Period::Day]);

it('shows each of many events of the same time once over the pages', function (string $table): void {
    ($this->insert)($table, array_map(
        fn (int $number): array => ['timestamp' => ($this->ago)($number % 3), 'execution_id' => sprintf('%02d', $number)], range(0, 50),
    ));

    $pages = [($this->list)($table), ($this->list)($table, page: 2)];
    $rows = array_merge(...array_column($pages, 'rows'));

    expect(array_column($pages, 'total'))->toBe([51, 51])
        ->and(array_column($pages, 'last_page'))->toBe([2, 2])
        ->and($pages[0]['rows'])->toHaveCount(50)
        ->and($rows)->toBe(($this->list)($table, perPage: 100)['rows'])
        ->and(array_unique(array_column($rows, 'execution')))->toHaveCount(51)
        ->and(($this->list)($table, page: 3))->toBe($pages[0]);
})->with('tables of a user');

it('says how many events there are beyond the last page that it reaches', function (): void {
    ($this->insert)('request_events', [['status' => 200]]);
    app(ClickHouse::class)->insert('event_rollups', [[
        'environment_uuid' => $this->environment->uuid, 'source' => 'user', 'group_hash' => md5('7'), 'outcome' => 'request',
        'bucket' => now()->startOfHour()->format('Y-m-d H:i:s'), 'labels' => ['7'], 'events' => 1_204_330,
    ]], Str::uuid7().':event_rollups');

    expect(($this->list)(ListUserEventsAction::REQUESTS, page: ListGroupEventsAction::LAST_PAGE + 1))
        ->toMatchArray(['total' => 1_204_331, 'page' => 1, 'last_page' => ListGroupEventsAction::LAST_PAGE]);
});

it('shows both of two exceptions that differ only in their message', function (): void {
    ($this->insert)('exception_events', [['message' => 'First'], ['message' => 'Second']]);

    expect(array_column(($this->list)(ListUserEventsAction::EXCEPTIONS)['rows'], 'message'))->toEqualCanonicalizing(['First', 'Second']);
});

it('takes the id as a value, whatever its characters', function (string $table, string $id): void {
    ($this->insert)($table, [['user' => $id, 'execution_id' => 'own'], ['user' => "{$id}x"], ['user' => '7']]);

    expect(array_column(($this->list)($table, $id)['rows'], 'execution'))->toBe(['own']);
})->with('tables of a user')->with(['0', "O'Bri\\en \"x\"", "' OR 1 = 1 --", "tab\tand\nline", '{user:String}', 'Zoë/ü?#%']);

it('has nothing for a user without events', function (string $table): void {
    expect(($this->list)($table, page: 3))->toBe(['rows' => [], 'total' => 0, 'page' => 1, 'last_page' => 1]);
})->with('tables of a user');

it('refuses a table without users', function (): void {
    ($this->list)('query_events');
})->throws(InvalidArgumentException::class);

it('fails instead of returning nothing when ClickHouse is unreachable', function (string $table): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->list)($table);
})->with('tables of a user')->throws(ClickHouseException::class);
