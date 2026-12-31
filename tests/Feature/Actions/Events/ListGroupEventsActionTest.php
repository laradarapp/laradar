<?php

declare(strict_types=1);

use App\Actions\Events\ListGroupEventsAction;
use App\DTOs\Events\TableQueryDto;
use App\Enums\Period;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\Definitions\CacheDefinition;
use App\Services\ClickHouse\Definitions\CommandDefinition;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\ExceptionDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\Definitions\JobDefinition;
use App\Services\ClickHouse\Definitions\MailDefinition;
use App\Services\ClickHouse\Definitions\NotificationDefinition;
use App\Services\ClickHouse\Definitions\OutgoingRequestDefinition;
use App\Services\ClickHouse\Definitions\QueryDefinition;
use App\Services\ClickHouse\Definitions\RequestDefinition;
use App\Services\ClickHouse\Definitions\ScheduledTaskDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();

    $this->list = fn (EventDefinition&HasGroupPage $definition, array $query = [], Period $period = Period::Day, int $perPage = 50): array => app(ListGroupEventsAction::class)(
        EventScope::forEnvironment($this->environment),
        $definition,
        md5('1'),
        new TableQueryDto(...[
            'window' => $period->window(30), 'search' => '', 'sort' => 'time', 'descending' => true, 'page' => 1, ...$query,
        ]),
        $perPage,
    );
    $this->insert = fn (string $table, array $rows) => app(ClickHouse::class)->insert($table, array_map(fn (array $row): array => [
        'environment_uuid' => $this->environment->uuid,
        'group_hash' => md5('1'),
        'timestamp' => now()->format('Y-m-d H:i:s.u'),
        ...$row,
    ], $rows), Str::uuid7().":{$table}");
    // What a request may sort by, of those the type has.
    $this->sorts = fn (HasGroupPage $definition): array => array_values(array_intersect(['time', 'duration'], array_keys($definition->eventColumns())));
    $this->ago = fn (int $seconds): string => now()->subSeconds($seconds)->format('Y-m-d H:i:s.u');
});

it('lists the events of one group as they were stored, by time and by any duration', function (
    EventDefinition&HasGroupPage $definition,
    array $events,
    array $columns,
): void {
    $rows = [];

    foreach ($events as $second => [$table, $event, $shown]) {
        $time = ($this->ago)($second);
        $id = (string) Str::uuid7(now()->subSeconds($second));
        ($this->insert)($table, [['timestamp' => $time, 'execution_id' => $id, ...$event]]);
        // Another group, which must not appear.
        ($this->insert)($table, [['timestamp' => $time, ...$event, 'group_hash' => md5('2')]]);
        $rows[] = [
            ...array_combine([...$columns, 'execution'], [$time, ...$shown, ['id' => $id, 'type' => null, 'name' => null]]),
            // What leads to the page of the user.
            ...(isset($event['user']) ? ['user_group' => $event['user'] === '' ? null : md5($event['user'])] : []),
        ];
    }

    // The newest is the first above, and the durations are in no order there.
    $byDuration = fn (int $sign): array => collect($rows)->sort(fn (array $a, array $b): int => [$a['duration'] === null, $sign * $a['duration'], $sign * strcmp($a['time'], $b['time'])]
        <=> [$b['duration'] === null, $sign * $b['duration'], 0])->values()->all();
    $rowsBy = fn (string $sort, bool $descending): array => ($this->list)($definition, ['sort' => $sort, 'descending' => $descending])['rows'];

    expect(($this->list)($definition))->toBe(['rows' => $rows, 'total' => count($rows), 'page' => 1, 'last_page' => 1])
        ->and($rowsBy('time', false))->toBe(array_reverse($rows));

    if (in_array('duration', $columns, true)) {
        expect($rowsBy('duration', true))->toBe($byDuration(-1))->and($rowsBy('duration', false))->toBe($byDuration(1));
    }
})->with([
    'requests' => fn (): array => [new RequestDefinition, [
        ['request_events', ['status' => 200, 'user' => '', 'duration' => 300], [200, null, 300]],
        ['request_events', ['status' => 500, 'user' => '7', 'duration' => 100], [500, '7', 100]],
        ['request_events', ['status' => 404, 'user' => '8', 'duration' => 200], [404, '8', 200]],
    ], ['time', 'status', 'user', 'duration']],
    'queries' => fn (): array => [new QueryDefinition, [
        ['query_events', ['connection' => 'pgsql', 'duration' => 300], ['pgsql', 300]],
        ['query_events', ['connection' => 'pgsql', 'duration' => 100], ['pgsql', 100]],
        ['query_events', ['connection' => 'pgsql', 'duration' => 200], ['pgsql', 200]],
    ], ['time', 'connection', 'duration']],
    'outgoing requests' => fn (): array => [new OutgoingRequestDefinition, [
        ['outgoing_request_events', ['status' => 200, 'duration' => 300], [200, 300]],
        ['outgoing_request_events', ['status' => 0, 'duration' => 100], [0, 100]],
        ['outgoing_request_events', ['status' => 503, 'duration' => 200], [503, 200]],
    ], ['time', 'status', 'duration']],
    'jobs, from both tables' => fn (): array => [new JobDefinition, [
        ['job_attempt_events', ['outcome' => 'processed', 'attempt' => 2, 'queue' => 'a', 'duration' => 300], ['processed', 2, 'a', 300]],
        ['queued_job_events', ['queue' => 'a'], ['queued', null, 'a', null]],
        ['job_attempt_events', ['outcome' => 'failed', 'queue' => 'a', 'duration' => 0], ['failed', null, 'a', 0]],
        ['queued_job_events', ['queue' => 'a'], ['queued', null, 'a', null]],
        ['job_attempt_events', ['outcome' => 'released', 'attempt' => 1, 'queue' => 'a', 'duration' => 200], ['released', 1, 'a', 200]],
    ], ['time', 'outcome', 'attempt', 'queue', 'duration']],
    'exceptions' => fn (): array => [new ExceptionDefinition, [
        ['exception_events', ['message' => 'No stock', 'handled' => 0, 'user' => ''], ['No stock', 0, null]],
        ['exception_events', ['message' => '', 'handled' => 1, 'user' => '7'], ['', 1, '7']],
    ], ['time', 'message', 'handled', 'user']],
    'commands' => fn (): array => [new CommandDefinition, [
        ['command_events', ['outcome' => 'successful', 'duration' => 300], ['successful', 300]],
        ['command_events', ['outcome' => 'failed', 'duration' => 100], ['failed', 100]],
        ['command_events', ['outcome' => 'successful', 'duration' => 200], ['successful', 200]],
    ], ['time', 'outcome', 'duration']],
    // One that ran in the background, or not at all, comes last by duration, whatever the direction.
    'scheduled tasks' => fn (): array => [new ScheduledTaskDefinition, [
        ['scheduled_task_events', ['outcome' => 'processed', 'is_timed' => 1, 'duration' => 300], ['processed', 300]],
        ['scheduled_task_events', ['outcome' => 'processed', 'is_timed' => 0], ['processed_untimed', null]],
        ['scheduled_task_events', ['outcome' => 'failed', 'is_timed' => 1, 'duration' => 0], ['failed', 0]],
        ['scheduled_task_events', ['outcome' => 'skipped', 'is_timed' => 0], ['skipped', null]],
        ['scheduled_task_events', ['outcome' => 'failed', 'is_timed' => 0], ['failed_untimed', null]],
        ['scheduled_task_events', ['outcome' => 'failed', 'is_timed' => 1, 'duration' => 200], ['failed', 200]],
    ], ['time', 'outcome', 'duration']],
    'mail' => fn (): array => [new MailDefinition, [
        ['mail_events', ['duration' => 300], [300]],
        ['mail_events', ['duration' => 100], [100]],
        ['mail_events', ['duration' => 200], [200]],
    ], ['time', 'duration']],
    'notifications' => fn (): array => [new NotificationDefinition, [
        ['notification_events', ['duration' => 300], [300]],
        ['notification_events', ['duration' => 100], [100]],
        ['notification_events', ['duration' => 200], [200]],
    ], ['time', 'duration']],
    'cache' => fn (): array => [new CacheDefinition, [
        ['cache_events', ['event' => 'hit'], ['hit']],
        ['cache_events', ['event' => 'write_failed'], ['write_failed']],
    ], ['time', 'event']],
]);

it('shows each of many equal events once over the pages', function (EventDefinition&HasGroupPage $definition, array $tables): void {
    // Only three moments. The durations of the shared rows tell them apart.
    storeEventGroups($this->environment->uuid, $tables, [1 => 51], fn (int $number): DateTimeInterface => now()->subSeconds($number % 3));
    $total = 51 * count($tables);

    foreach (($this->sorts)($definition) as $sort) {
        foreach ([true, false] as $descending) {
            $pages = array_map(
                fn (int $page): array => ($this->list)($definition, ['page' => $page, 'sort' => $sort, 'descending' => $descending]),
                range(1, (int) ceil($total / 50)),
            );
            $rows = array_merge(...array_column($pages, 'rows'));
            $all = ($this->list)($definition, ['sort' => $sort, 'descending' => $descending], perPage: 200)['rows'];

            expect(array_unique(array_column($pages, 'total')))->toBe([$total])
                ->and(array_column($pages, 'last_page'))->toBe(array_fill(0, count($pages), count($pages)))
                ->and($pages[0]['rows'])->toHaveCount(50)
                ->and($rows)->toBe($all)->toHaveCount($total);
        }
    }

    expect(($this->list)($definition, ['page' => 9]))->toBe(($this->list)($definition));
})->with('definitions with a group page');

it('counts exactly the events of the period', function (EventDefinition&HasGroupPage $definition, array $tables, Period $period): void {
    $window = $period->window(30);
    $times = [$window->start, $window->end() - 1, $window->start - 1, $window->end()];
    storeEventGroups($this->environment->uuid, $tables, [1 => 12, 2 => 4], fn (int $number): DateTimeInterface => now()
        ->toImmutable()->setTimestamp($times[$number % 4]));

    $list = ($this->list)($definition, [], $period);

    expect($list['total'])->toBe(6 * count($tables))->and($list['rows'])->toHaveCount($list['total']);
})->with('definitions with a group page')->with([Period::Hour, Period::Day]);

it('says how many events there are beyond the last page that it reaches', function (): void {
    ($this->insert)('request_events', [['status' => 200]]);
    app(ClickHouse::class)->insert('event_rollups', [[
        'environment_uuid' => $this->environment->uuid, 'source' => 'request', 'group_hash' => md5('1'), 'outcome' => '2xx',
        'bucket' => now()->startOfHour()->format('Y-m-d H:i:s'), 'labels' => ['GET', '', '/'], 'events' => 1_204_330,
    ]], Str::uuid7().':event_rollups');

    $past = ($this->list)(new RequestDefinition, ['page' => ListGroupEventsAction::LAST_PAGE + 1]);

    expect($past)->toMatchArray(['total' => 1_204_331, 'page' => 1, 'last_page' => ListGroupEventsAction::LAST_PAGE])
        ->and($past['rows'])->toHaveCount(1)
        ->and(($this->list)(new RequestDefinition, ['page' => ListGroupEventsAction::LAST_PAGE])['page'])->toBe(ListGroupEventsAction::LAST_PAGE);
});

it('lists the latest few', function (): void {
    ($this->insert)('query_events', array_map(fn (int $second): array => ['timestamp' => ($this->ago)($second)], range(0, 9)));

    $latest = ($this->list)(new QueryDefinition, perPage: ListGroupEventsAction::LATEST);

    expect($latest['total'])->toBe(10)
        ->and(array_column($latest['rows'], 'time'))->toBe(array_map($this->ago, range(0, 5)));
});

it('calls a user by username, name or id, and a guest nothing', function (): void {
    ($this->insert)('request_events', array_map(
        fn (string $user, int $second): array => ['user' => $user, 'timestamp' => ($this->ago)($second)],
        ['1', '2', '3', '', '1'], range(0, 4),
    ));
    app(ClickHouse::class)->insert('user_details', array_map(fn (array $details): array => [
        'environment_uuid' => $this->environment->uuid, 'timestamp' => ($this->ago)(0), ...$details,
    ], [
        ['user_id' => '1', 'name' => 'Zoë', 'username' => 'zoe@acme.test'],
        ['user_id' => '2', 'name' => 'Tom', 'username' => ''],
    ]), Str::uuid7().':user_details');

    $rows = ($this->list)(new RequestDefinition)['rows'];

    expect(array_column($rows, 'user'))->toBe(['zoe@acme.test', 'Tom', '3', null, 'zoe@acme.test'])
        ->and(array_column($rows, 'user_group'))->toBe([md5('1'), md5('2'), md5('3'), null, md5('1')]);
});

it('shows both of two exceptions that differ only in their message', function (): void {
    ($this->insert)('exception_events', [['message' => 'First'], ['message' => 'Second']]);

    expect(array_column(($this->list)(new ExceptionDefinition)['rows'], 'message'))->toEqualCanonicalizing(['First', 'Second']);
});

it('names the user of an exception, where there is one', function (): void {
    ($this->insert)('exception_events', [
        ['user' => '', 'timestamp' => ($this->ago)(0)], ['user' => '1', 'timestamp' => ($this->ago)(1)],
    ]);
    app(ClickHouse::class)->insert('user_details', [[
        'environment_uuid' => $this->environment->uuid, 'timestamp' => ($this->ago)(0), 'user_id' => '1', 'name' => 'Zoë', 'username' => 'zoe@acme.test',
    ]], Str::uuid7().':user_details');

    expect(array_column(($this->list)(new ExceptionDefinition)['rows'], 'user'))->toBe([null, 'zoe@acme.test']);
});

it('names what ran an event that is no execution itself, and asks for all of them at once', function (
    EventDefinition&HasGroupPage $definition,
    string $table,
): void {
    [$request, $job, $missing] = array_map(fn (int $second): string => (string) Str::uuid7(now()->subSeconds($second)), [0, 1, 2]);
    $old = (string) Str::uuid7(now()->subDays(93));
    ($this->insert)('request_events', [['execution_id' => $request, 'method' => 'GET', 'path' => '/orders']]);
    ($this->insert)('job_attempt_events', [['execution_id' => $job, 'class' => 'App\Jobs\Charge']]);
    ($this->insert)($table, array_map(
        fn (string $id, int $second): array => ['execution_id' => $id, 'timestamp' => ($this->ago)($second)],
        [$request, $job, $missing, 'execution', $old, $request], range(0, 5),
    ));

    expect(array_column(($this->list)($definition)['rows'], 'execution'))->toBe([
        $first = ['id' => $request, 'type' => 'request', 'name' => 'GET /orders'],
        ['id' => $job, 'type' => 'job', 'name' => 'App\Jobs\Charge'],
        ['id' => $missing, 'type' => null, 'name' => null],
        // Neither leads anywhere.
        null, null,
        $first,
    ]);
})->with([
    'queries' => fn (): array => [new QueryDefinition, 'query_events'],
    'outgoing requests' => fn (): array => [new OutgoingRequestDefinition, 'outgoing_request_events'],
    'exceptions' => fn (): array => [new ExceptionDefinition, 'exception_events'],
    'mail' => fn (): array => [new MailDefinition, 'mail_events'],
    'notifications' => fn (): array => [new NotificationDefinition, 'notification_events'],
    'cache' => fn (): array => [new CacheDefinition, 'cache_events'],
]);

it('leads from a request, job, command or task to its execution without looking it up', function (): void {
    $id = (string) Str::uuid7(now());
    ($this->insert)('request_events', [['execution_id' => $id, 'method' => 'GET', 'path' => '/orders']]);
    ($this->insert)('queued_job_events', [['execution_id' => $id]]);
    ($this->insert)('command_events', [['execution_id' => $id, 'name' => 'orders:export']]);
    ($this->insert)('scheduled_task_events', [['execution_id' => $id, 'name' => 'orders:export']]);

    foreach ([new RequestDefinition, new JobDefinition, new CommandDefinition, new ScheduledTaskDefinition] as $definition) {
        expect(($this->list)($definition)['rows'][0]['execution'])->toBe(['id' => $id, 'type' => null, 'name' => null]);
    }
});

it('has nothing for a group without events', function (): void {
    expect(($this->list)(new JobDefinition, ['page' => 3]))->toBe(['rows' => [], 'total' => 0, 'page' => 1, 'last_page' => 1]);
});

it('refuses to sort by anything else', function (EventDefinition&HasGroupPage $definition, string $sort): void {
    ($this->list)($definition, ['sort' => $sort]);
})->with([
    'another column' => fn (): array => [new RequestDefinition, 'status'],
    'a duration that the type does not have' => fn (): array => [new ExceptionDefinition, 'duration'],
])->throws(InvalidArgumentException::class);

it('fails instead of returning nothing when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->list)(new RequestDefinition);
})->throws(ClickHouseException::class);
