<?php

declare(strict_types=1);

use App\Actions\Events\FindExecutionsAction;
use App\Actions\Events\FindQueuingExecutionAction;
use App\Actions\Events\SummariseEventsAction;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->id = fn (?CarbonInterface $time = null): string => (string) Str::uuid7($time ?? now());
    $this->url = fn (string $id, string $query = ''): string => "/environments/{$this->environment->uuid}/executions/{$id}{$query}";
    $this->show = fn (string $id): array => array_intersect_key(eventPage($this->user, ($this->url)($id)), ['execution' => 0, 'timeline' => 0]);
    $this->nothing = fn (string $id): array => [
        'execution' => [
            'id' => $id, 'type' => null, 'name' => null, 'group' => null, 'result' => null, 'moment' => null, 'duration' => null,
            'user' => null, 'user_group' => null, 'queue' => null, 'job_id' => null, 'attempt' => null, 'expression' => null, 'server' => null, 'queued_by' => null,
        ],
        'timeline' => ['rows' => [], 'total' => 0],
    ];
    $this->unreachable = function (): void {
        config(['laradar.clickhouse.port' => 1]);
        app()->forgetInstance(ClickHouse::class);
        Exceptions::fake();
    };
});

it('opens without waiting for ClickHouse, and keeps the period for its links', function (string $query, string $period): void {
    ($this->unreachable)();

    $this->actingAs($this->user)->get(($this->url)(($this->id)(), $query))->assertOk()->assertInertia(
        fn (AssertableInertia $inertia): AssertableInertia => $inertia
            ->component('Events/Execution')
            ->where('team.id', $this->environment->team->id)
            ->where('environment.uuid', $this->environment->uuid)
            ->where('period', $period)
            ->missing('execution')->missing('timeline'),
    );
    Exceptions::assertNothingReported();
})->with([['', '24H'], ['?period=7D', '7D'], ['?period[]=7D', '24H']]);

it('shows what an execution was, and what was recorded during it', function (string $type, array $record, array $shown): void {
    $id = ($this->id)();
    $start = (int) now()->getPreciseTimestamp(6);
    storeRecords($this->environment, [
        eventRecord('query', ['execution_id' => $id, 'timestamp' => $start + 340, 'duration' => 90, 'sql' => 'select 1', 'connection' => 'pgsql']),
        eventRecord('log', ['execution_id' => $id, 'timestamp' => $start + 341, 'level' => 'info', 'message' => 'Done']),
        eventRecord($type, ['execution_id' => $id, 'timestamp' => $start, 'duration' => 48_213, ...$record]),
        eventRecord('user', ['id' => '7', 'name' => 'Zoë', 'username' => 'zoe@acme.test']),
    ]);

    ['execution' => $execution, 'timeline' => $timeline] = ($this->show)($id);

    expect($execution)->toMatchArray(['id' => $id, 'moment' => $start, 'duration' => 48_213, 'queued_by' => null, ...$shown])
        ->and($execution['group'])->toMatch('/^[0-9a-f]{32}$/')
        ->and($timeline['total'])->toBe(2)
        ->and($timeline['rows'][0]['group'])->toMatch('/^[0-9a-f]{32}$/')
        ->and(array_map(fn (array $row): array => array_diff_key($row, ['group' => 0]), $timeline['rows']))->toBe([
            ['offset' => 340, 'kind' => 'query', 'label' => 'select 1', 'is_label_cut' => false, 'detail' => 'pgsql', 'is_detail_cut' => false, 'duration' => 90, 'attempts' => null, 'open' => 'query.'.($start + 340).'.0'],
            ['offset' => 341, 'kind' => 'log', 'label' => 'Done', 'is_label_cut' => false, 'detail' => 'info', 'is_detail_cut' => false, 'duration' => null, 'attempts' => null, 'open' => 'log.'.($start + 341).'.0'],
        ])
        ->and($timeline['rows'][1]['group'])->toBeNull();
})->with([
    'request' => [
        'request', ['method' => 'POST', 'domain' => '', 'path' => '/checkout', 'status' => 500, 'user' => '7'],
        ['type' => 'request', 'name' => 'POST /checkout', 'result' => '500', 'user' => 'zoe@acme.test', 'user_group' => md5('7')],
    ],
    'request of a guest' => ['request', ['method' => 'GET', 'domain' => '', 'path' => '/', 'user' => '', 'server' => null], ['name' => 'GET /', 'user' => null, 'user_group' => null, 'attempt' => null, 'server' => null]],
    'job' => [
        'job_attempt', ['class' => 'App\Jobs\Charge', 'queue' => 'payments', 'job_id' => 'abc', 'outcome' => 'failed', 'attempt' => 2, 'server' => 'worker-1'],
        ['type' => 'job', 'name' => 'App\Jobs\Charge', 'result' => 'failed', 'queue' => 'payments', 'job_id' => 'abc', 'user' => null, 'user_group' => null, 'attempt' => 2, 'server' => 'worker-1'],
    ],
    'command' => ['command', ['name' => 'orders:export'], ['type' => 'command', 'name' => 'orders:export']],
    'scheduled task' => [
        'scheduled_task', ['name' => 'orders:export', 'expression' => '0 3 * * *', 'outcome' => 'processed'],
        ['type' => 'scheduled_task', 'name' => 'orders:export', 'expression' => '0 3 * * *'],
    ],
]);

it('opens the message and the stack trace of an exception by the id that its line has', function (): void {
    $id = ($this->id)();
    $moment = (int) now()->getPreciseTimestamp(6) + 7;
    $frames = [['file' => 'vendor/a/b.php', 'line' => 3, 'class' => '', 'function' => '{closure}']];
    // Longer than what the line itself has of it.
    $message = str_repeat('é', 600);
    storeRecords($this->environment, [
        eventRecord('query', ['execution_id' => $id]),
        eventRecord('exception', ['execution_id' => $id, 'timestamp' => $moment, 'message' => $message, 'frames' => $frames]),
        eventRecord('exception', ['execution_id' => $id, 'timestamp' => $moment + 1, 'message' => 'Older', 'frames' => null]),
    ]);

    [, $open, $older] = array_column(($this->show)($id)['timeline']['rows'], 'open');
    expect($open)->toMatch("/^[0-9a-f]{32}\.{$moment}$/")
        ->and(eventPage($this->user, ($this->url)($id, "?open={$open}"), 'opened'))
        ->toMatchArray(['query' => ['open' => $open], 'opened' => ['id' => $open, 'message' => $message, 'frames' => $frames]])
        ->and(eventPage($this->user, ($this->url)($id, "?open={$older}"), 'opened')['opened'])->toBe(['id' => $older, 'message' => 'Older', 'frames' => []]);

    // The same line of an execution in another environment.
    $other = Environment::factory()->for($this->environment->team)->create();
    expect(eventPage($this->user, "/environments/{$other->uuid}/executions/{$id}?open={$open}", 'opened')['opened'])
        ->toBe(['id' => $open, 'message' => null, 'frames' => []]);
});

it('opens the whole of a log line, also when others look the same', function (): void {
    $id = ($this->id)();
    $moment = (int) now()->getPreciseTimestamp(6) + 7;
    $long = str_repeat('é', 600);
    $log = fn (string $message, array $context, int $after = 0, string $level = 'error'): string => eventRecord('log', [
        'execution_id' => $id, 'timestamp' => $moment + $after, 'level' => $level, 'message' => $message, 'context' => $context,
        'execution_type' => 'command', 'execution_name' => 'orders:export',
    ]);
    storeRecords($this->environment, [
        // The timeline cuts these two to the same text, and the next two differ in the level or the context alone.
        $log("{$long}a", ['n' => 1]),
        $log("{$long}b", ['n' => 2]),
        $log('Same', ['n' => 3]),
        $log('Same', ['n' => 4]),
        $log('Same', ['n' => 5], level: 'info'),
        $log("SQLSTATE[HY000]\n  insert", ['user' => ['id' => 7, 'token' => '[redacted]']], after: 1),
        eventRecord('log', ['execution_id' => ($this->id)(), 'timestamp' => $moment, 'message' => 'Of another execution']),
    ]);
    $open = fn (string $line, ?Environment $environment = null): array => eventPage(
        $this->user, '/environments/'.($environment ?? $this->environment)->uuid."/executions/{$id}?open={$line}", 'opened',
    );

    $rows = ($this->show)($id)['timeline']['rows'];
    $ids = array_column($rows, 'open');
    expect($ids)->toBe([...array_map(fn (int $position): string => "log.{$moment}.{$position}", range(0, 4)), 'log.'.($moment + 1).'.0']);

    $lines = array_map(fn (string $line): array => $open($line)['opened']['line'], $ids);
    // Each line opens as what it shows, and none twice.
    expect(array_map(fn (array $line): array => [mb_substr($line['message'], 0, 500), $line['level']], $lines))
        ->toBe(array_map(fn (array $row): array => [$row['label'], $row['detail']], $rows))
        ->and(collect($lines)->take(5)->pluck('context.0.value')->sort()->values()->all())->toBe(['1', '2', '3', '4', '5'])
        ->and($open($ids[5]))->toMatchArray(['query' => ['open' => $ids[5]], 'opened' => ['id' => $ids[5], 'line' => [
            'time' => now()->addMicroseconds(8)->format('Y-m-d\TH:i:s.u\Z'),
            'level' => 'error',
            'message' => "SQLSTATE[HY000]\n  insert",
            'context' => [['key' => 'user.id', 'value' => '7'], ['key' => 'user.token', 'value' => '[redacted]']],
            'context_is_cut' => false,
            'execution' => $id,
            'execution_type' => 'command',
            'execution_name' => 'orders:export',
        ]]]);

    // A place after the last one, and the same line of an execution in another environment.
    $other = Environment::factory()->for($this->environment->team)->create();
    expect($open("log.{$moment}.5")['opened'])->toBe(['id' => "log.{$moment}.5", 'line' => null])
        ->and($open($ids[5], $other)['opened'])->toBe(['id' => $ids[5], 'line' => null]);
});

it('opens the whole of a query with its figures over the period, also when others look the same', function (): void {
    $id = ($this->id)();
    $moment = (int) now()->getPreciseTimestamp(6) + 7;
    $long = 'select '.str_repeat('é', 600);
    $query = fn (string $sql, int $duration, array $record = []): string => eventRecord('query', [
        'execution_id' => $id, 'timestamp' => $moment, 'sql' => $sql, 'connection' => 'pgsql', 'duration' => $duration,
        'execution_type' => 'command', 'execution_name' => 'orders:export', ...$record,
    ]);
    storeRecords($this->environment, [
        // The timeline cuts these two to the same text, and the next two differ in the duration alone.
        $query("{$long}a", 50),
        $query("{$long}b", 40),
        $query('select 1', 30),
        $query('select 1', 10),
        $query('select 1', 20, ['connection' => 'mysql', 'execution_type' => null, 'execution_name' => null]),
        // Nothing tells these two apart.
        $query('select 2', 5),
        $query('select 2', 5),
        // At the same moment too, and counted apart.
        eventRecord('log', ['execution_id' => $id, 'timestamp' => $moment]),
        // The same query, of another execution and of before the last hour.
        $query('select 1', 80, ['execution_id' => ($this->id)(), 'timestamp' => $moment - 7_200_000_000]),
    ]);
    $open = fn (string $line, string $period = '', ?Environment $environment = null): array => eventPage(
        $this->user, '/environments/'.($environment ?? $this->environment)->uuid."/executions/{$id}?open={$line}{$period}", 'opened',
    );

    $rows = array_values(array_filter(($this->show)($id)['timeline']['rows'], fn (array $row): bool => $row['kind'] === 'query'));
    $ids = array_column($rows, 'open');
    expect($ids)->toBe(array_map(fn (int $position): string => "query.{$moment}.{$position}", range(0, 6)));

    // Each opens as what its line shows, and none twice but the two that are equal.
    $events = array_map(fn (string $line): array => $open($line)['opened']['event'], $ids);
    expect(array_map(fn (array $event): array => [mb_substr($event['sql'], 0, 500), $event['connection'], $event['duration']], $events))
        ->toBe(array_map(fn (array $row): array => [$row['label'], $row['detail'], $row['duration']], $rows))
        ->and(array_count_values(array_column($events, 'sql'))['select 2'])->toBe(2)
        ->and(collect($events)->pluck('sql')->unique()->sort()->values()->all())->toBe(['select 1', 'select 2', "{$long}a", "{$long}b"]);

    $position = array_search(['select 1', 'pgsql', 30], array_map(fn (array $event): array => [$event['sql'], $event['connection'], $event['duration']], $events), true);
    $unrecorded = array_search('mysql', array_column($events, 'connection'), true);
    ['query' => $asked, 'opened' => $opened] = $open($ids[$position]);
    expect($asked)->toBe(['open' => $ids[$position]])
        ->and($opened['id'])->toBe($ids[$position])
        ->and($opened['event'])->toBe([
            'sql' => 'select 1', 'connection' => 'pgsql', 'duration' => 30, 'execution_type' => 'command', 'execution_name' => 'orders:export',
        ])
        ->and($opened['summary'])->toMatchArray(['events' => 3, 'total_time' => 120, 'average' => 40, 'slowest' => 80])
        // As on the page of the query.
        ->and($opened['summary'])->toBe(eventPage($this->user, "/environments/{$this->environment->uuid}/queries/{$rows[$position]['group']}")['summary'])
        ->and($open($ids[$position], '&period=1H')['opened']['summary'])->toMatchArray(['events' => 2, 'total_time' => 40, 'average' => 20])
        ->and($events[$unrecorded])->toMatchArray(['execution_type' => null, 'execution_name' => '']);

    // A place after the last one, and the same line of an execution in another environment.
    $other = Environment::factory()->for($this->environment->team)->create();
    $nothing = ['event' => null, 'summary' => null];
    expect($open("query.{$moment}.7")['opened'])->toBe(['id' => "query.{$moment}.7", ...$nothing])
        ->and($open($ids[0], '', $other)['opened'])->toBe(['id' => $ids[0], ...$nothing])
        ->and(eventPage($this->user, ($this->url)(($this->id)(), "?open={$ids[0]}"), 'opened')['opened'])->toBe(['id' => $ids[0], ...$nothing]);
});

it('opens an outgoing request with the figures of its host', function (): void {
    $id = ($this->id)();
    $moment = (int) now()->getPreciseTimestamp(6) + 7;
    $request = fn (int $status, int $duration): string => eventRecord('outgoing_request', [
        'execution_id' => $id, 'timestamp' => $moment, 'host' => 'api.example.com', 'status' => $status, 'duration' => $duration,
        'execution_type' => 'job', 'execution_name' => 'App\Jobs\Charge',
    ]);
    // The timeline orders them by status, which is not the order of their durations.
    storeRecords($this->environment, [$request(503, 20), $request(0, 10), $request(200, 30)]);

    $rows = ($this->show)($id)['timeline']['rows'];
    $opened = array_map(fn (array $row): array => eventPage($this->user, ($this->url)($id, "?open={$row['open']}"), 'opened')['opened'], $rows);

    expect(array_column($rows, 'open'))->toBe(["outgoing.{$moment}.0", "outgoing.{$moment}.1", "outgoing.{$moment}.2"])
        ->and(array_column($opened, 'event'))->toBe(array_map(fn (array $row): array => [
            'host' => 'api.example.com', 'status' => (int) $row['detail'], 'duration' => $row['duration'],
            'execution_type' => 'job', 'execution_name' => 'App\Jobs\Charge',
        ], $rows))
        ->and(array_column($rows, 'detail'))->toBe(['0', '200', '503'])
        ->and($opened[0]['summary'])->toMatchArray(['events' => 3, 'success' => 1, 'client_errors' => 0, 'server_errors' => 1, 'average' => 20, 'slowest' => 30]);
});

it('shows an open query without its figures when only these cannot be read', function (): void {
    $id = ($this->id)();
    $moment = (int) now()->getPreciseTimestamp(6);
    storeRecords($this->environment, [eventRecord('query', ['execution_id' => $id, 'timestamp' => $moment, 'sql' => 'select 1'])]);
    Exceptions::fake();
    app()->bind(SummariseEventsAction::class, fn (): SummariseEventsAction => new SummariseEventsAction(new ClickHouse('127.0.0.1', 1, 'none', 'none', '')));

    $opened = eventPage($this->user, ($this->url)($id, "?open=query.{$moment}.0"), 'opened')['opened'];

    expect($opened['event']['sql'])->toBe('select 1')->and($opened['summary'])->toBeNull();
    Exceptions::assertReportedCount(1);
});

it('says that an open line is unavailable when ClickHouse is unreachable', function (string $open): void {
    ($this->unreachable)();

    expect(eventPage($this->user, ($this->url)(($this->id)(), "?open={$open}"), 'opened'))
        ->toMatchArray(['query' => ['open' => $open], 'opened' => null]);
    Exceptions::assertReportedCount(1);
})->with(['log line' => 'log.1798600000000000.0', 'query' => 'query.1798600000000000.0', 'outgoing request' => 'outgoing.1798600000000000.0', 'exception' => md5('1').'.1']);

it('ignores an open line that is no such id', function (string $open): void {
    $page = $this->actingAs($this->user)->get(($this->url)(($this->id)(), "?open={$open}"))->viewData('page');

    expect($page['props']['query'])->toBe(['open' => null])->and($page['deferredProps'])->not->toHaveKey('opened');
})->with(['', md5('1'), '01a2c14b-f42b-7c31-9e0b-5d2f7a4486c1.1', md5('1').'.x', 'log.1', 'log.1.x', 'log.1.0000', 'log.12345678901234567.0', 'log.-1.0', 'query.1', 'outgoing_request.1.0', 'mail.1.0']);

it('links a queued job with its attempts, in both directions', function (): void {
    [$request, $first, $last] = [($this->id)(), ($this->id)(), ($this->id)()];
    [$job, $waiting] = [(string) Str::uuid(), (string) Str::uuid()];
    $start = (int) now()->getPreciseTimestamp(6);
    $of = fn (string $id, int $after, array $record = []): array => [
        'execution_id' => $id, 'timestamp' => $start + $after, 'job_id' => $job, 'class' => 'App\Jobs\Charge', 'queue' => 'payments', ...$record,
    ];
    storeRecords($this->environment, [
        eventRecord('request', ['execution_id' => $request, 'timestamp' => $start, 'method' => 'POST', 'domain' => '', 'path' => '/checkout']),
        eventRecord('queued_job', $of($request, 10)),
        eventRecord('queued_job', $of($request, 20, ['job_id' => $waiting])),
        eventRecord('job_attempt', $of($first, 1_000, ['outcome' => 'released', 'attempt' => 1])),
        eventRecord('job_attempt', $of($last, 2_000, ['outcome' => 'processed', 'attempt' => null])),
    ]);

    expect(array_column(($this->show)($request)['timeline']['rows'], 'attempts'))->toBe([
        ['total' => 2, 'rows' => [
            ['id' => $last, 'outcome' => 'processed', 'attempt' => null, 'moment' => $start + 2_000],
            ['id' => $first, 'outcome' => 'released', 'attempt' => 1, 'moment' => $start + 1_000],
        ]],
        ['total' => 0, 'rows' => []],
    ])->and(($this->show)($last)['execution']['queued_by'])->toBe(['id' => $request, 'type' => 'request', 'name' => 'POST /checkout']);
});

it('is unavailable when only what queued an attempt cannot be read, after one report', function (): void {
    $id = ($this->id)();
    storeRecords($this->environment, [eventRecord('job_attempt', ['execution_id' => $id, 'job_id' => (string) Str::uuid()])]);
    Exceptions::fake();
    $unreachable = new ClickHouse('127.0.0.1', 1, 'none', 'none', '');
    app()->bind(FindQueuingExecutionAction::class, fn (): FindQueuingExecutionAction => new FindQueuingExecutionAction(
        $unreachable, app(FindExecutionsAction::class),
    ));

    expect(($this->show)($id))->toBe(['execution' => null, 'timeline' => null]);
    Exceptions::assertReportedCount(1);
});

it('shows the events of an execution whose own record is missing', function (): void {
    $id = ($this->id)();
    storeRecords($this->environment, [eventRecord('query', ['execution_id' => $id])]);

    $shown = ($this->show)($id);

    expect($shown['execution'])->toBe(($this->nothing)($id)['execution'])->and($shown['timeline']['total'])->toBe(1);
});

it('says the same of a guessed id as of one of another environment', function (): void {
    $id = ($this->id)();
    storeRecords(Environment::factory()->create(), [eventRecord('request', ['execution_id' => $id]), eventRecord('query', ['execution_id' => $id])]);

    expect(($this->show)($id))->toBe(($this->nothing)($id))
        ->and(($this->show)($guessed = ($this->id)()))->toBe(($this->nothing)($guessed));
});

it('reads nothing for an id of a time of which nothing can be stored', function (): void {
    ($this->unreachable)();
    $id = ($this->id)(now()->subDays(93));

    expect(($this->show)($id))->toBe(($this->nothing)($id));
    Exceptions::assertNothingReported();
});

it('has no page for what is not such an id', function (string $id): void {
    $this->actingAs($this->user)->get(($this->url)($id))->assertNotFound();
})->with([
    'another version' => '01a2c14b-f42b-4c31-9e0b-5d2f7a4486c1',
    'capitals' => '01A2C14B-F42B-7C31-9E0B-5D2F7A4486C1',
    'too short' => '01a2c14b-f42b-7c31-9e0b-5d2f7a4486c',
    'text' => 'latest',
]);

it('says that it is unavailable when ClickHouse is unreachable, after asking once', function (): void {
    ($this->unreachable)();

    expect(($this->show)(($this->id)()))->toBe(['execution' => null, 'timeline' => null]);
    Exceptions::assertReported(ClickHouseException::class);
    Exceptions::assertReportedCount(1);
});

it('refuses a non-member, also when only the timeline is asked for', function (): void {
    $this->actingAs(User::factory()->create());
    $url = ($this->url)(($this->id)());

    $this->get($url)->assertForbidden();
    $this->get($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Events/Execution',
        'X-Inertia-Partial-Data' => 'execution,timeline',
    ])->assertForbidden();

    foreach ([md5('1').'.1', 'log.1.0', 'query.1.0', 'outgoing.1.0'] as $open) {
        $this->get("{$url}?open={$open}", [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'Events/Execution',
            'X-Inertia-Partial-Data' => 'opened',
        ])->assertForbidden();
    }
});
