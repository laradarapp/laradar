<?php

declare(strict_types=1);

use App\Actions\Events\ChartEventsAction;
use App\Actions\Events\FindExceptionAction;
use App\Actions\Events\FindExecutionEventAction;
use App\Actions\Events\FindExecutionsAction;
use App\Actions\Events\FindGroupAction;
use App\Actions\Events\FindJobAttemptsAction;
use App\Actions\Events\FindLogLineAction;
use App\Actions\Events\FindQueuingExecutionAction;
use App\Actions\Events\FindUserAction;
use App\Actions\Events\ListCallersAction;
use App\Actions\Events\ListEventGroupsAction;
use App\Actions\Events\ListExecutionEventsAction;
use App\Actions\Events\ListGroupEventsAction;
use App\Actions\Events\ListLogsAction;
use App\Actions\Events\ListUserEventsAction;
use App\Actions\Events\ListWorkAction;
use App\Actions\Events\SummariseEventsAction;
use App\DTOs\Events\ExecutionIdDto;
use App\DTOs\Events\OpenLineDto;
use App\DTOs\Events\TableQueryDto;
use App\Enums\Period;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\CommandDefinition;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\ExceptionDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\Definitions\LogDefinition;
use App\Services\ClickHouse\Definitions\QueryDefinition;
use App\Services\ClickHouse\Definitions\RunsWork;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;
use App\Services\ClickHouse\TeamEnvironmentsScope;
use Illuminate\Support\Str;

it('reads the events of one environment only', function (EventDefinition $definition, array $tables, Period $period): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    [$own, $other] = Environment::factory()->count(2)->create();
    $window = $period->window(30);

    // The same groups, users and times in both, and rows in the window before as well.
    $store = function (Environment $environment, array $counts) use ($tables, $window): void {
        storeEventGroups($environment->uuid, $tables, $counts, fn (int $number): DateTimeInterface => now()->toImmutable()
            ->setTimestamp($number % 2 === 0 ? $window->end() - 1 : $window->start - 1));
        app(ClickHouse::class)->insert('user_details', [[
            // The name has the 1 that is searched for below, which a UUID may lack.
            'environment_uuid' => $environment->uuid, 'user_id' => '1',
            'name' => "User 1 of {$environment->uuid}",
            'timestamp' => now()->format('Y-m-d H:i:s.u'),
        ]], Str::uuid7().':user_details');
    };

    $read = function (Environment $environment) use ($definition, $window): array {
        $scope = EventScope::forEnvironment($environment);
        $query = new TableQueryDto($window, search: '', sort: $definition->defaultSort(), descending: true, page: 1);
        // A search of its own, because the total of log lines is counted differently then.
        $search = new TableQueryDto($window, search: '1', sort: $definition->defaultSort(), descending: true, page: 1);
        $list = fn (TableQueryDto $query): array => $definition instanceof LogDefinition
            ? app(ListLogsAction::class)($scope, $query)
            : app(ListEventGroupsAction::class)($scope, $definition, $query);

        return [
            'table' => $list($query),
            'found' => $list($search),
            // Counted differently too.
            ...($definition instanceof LogDefinition ? [
                'lines of a level' => $list(new TableQueryDto($window, search: '', sort: 'time', descending: true, page: 1, level: 'info')),
            ] : []),
            'chart' => app(ChartEventsAction::class)($scope, $definition, $window),
            'summary' => app(SummariseEventsAction::class)($scope, $definition, $window),
            ...($definition instanceof HasGroupPage ? [
                'events of a group' => app(ListGroupEventsAction::class)(
                    $scope, $definition, md5('1'), new TableQueryDto($window, search: '', sort: 'time', descending: true, page: 1),
                ),
                'chart of a group' => app(ChartEventsAction::class)($scope, $definition, $window, group: md5('1')),
                'summary of a group' => app(SummariseEventsAction::class)($scope, $definition, $window, md5('1')),
            ] : []),
            ...($definition instanceof UserDefinition ? [
                'chart of a user' => app(ChartEventsAction::class)($scope, $definition, $window, $definition->seriesOfOne(), md5('1')),
                'summary of a user' => app(SummariseEventsAction::class)($scope, $definition, $window, md5('1')),
            ] : []),
        ];
    };

    $store($own, [1 => 28, 2 => 28]);
    $alone = $read($own);

    $store($other, [1 => 56, 2 => 56, 3 => 56]);
    $ofOther = $read($other);

    expect($alone['summary']['events'])->toBe(28 * count($tables))
        ->and($ofOther['summary']['events'])->toBe(84 * count($tables));

    foreach ($read($own) as $part => $figures) {
        expect($figures)->toBe($alone[$part], "The {$part} changed with the other environment")
            ->and($figures)->not->toBe($ofOther[$part], "The {$part} would not show a leak");
    }
})->with('event definitions')->with([Period::Hour, Period::Day]);

it('reads an execution and its events of one environment only, also when another has the same id', function (): void {
    [$own, $other] = Environment::factory()->count(2)->create();
    $id = (string) Str::uuid7(now());
    // The other one has more events than fit on a page, so that their total is counted as well.
    $store = function (Environment $environment, string $name, int $count) use ($id): void {
        $insert = fn (string $table, array $rows) => app(ClickHouse::class)->insert($table, array_map(fn (array $row): array => [
            'environment_uuid' => $environment->uuid, 'group_hash' => md5('1'), 'execution_id' => $id,
            'timestamp' => now()->format('Y-m-d H:i:s.u'), ...$row,
        ], $rows), Str::uuid7().":{$table}");
        $insert('command_events', [['name' => $name]]);
        $insert('query_events', array_fill(0, $count, ['sql' => $name]));
        $insert('cache_events', [['key' => $name]]);
    };
    $read = function (Environment $environment) use ($id): array {
        $scope = EventScope::forEnvironment($environment);
        $execution = app(FindExecutionsAction::class)($scope, [$id])[$id] ?? null;
        $events = app(ListExecutionEventsAction::class)($scope, ExecutionIdDto::from($id), $execution);

        return [$execution['name'] ?? null, array_values(array_unique(array_column($events['rows'], 'label'))), $events['total']];
    };

    $store($other, 'other', 600);
    expect($read($own))->toBe([null, [], 0])->and($read($other))->toBe(['other', ['other'], 601]);

    $store($own, 'own', 500);
    expect($read($own))->toBe(['own', ['own'], 501]);
});

it('never names what ran an event from another environment', function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    [$own, $other] = Environment::factory()->count(2)->create();
    $id = (string) Str::uuid7(now());
    $insert = fn (Environment $environment, string $table, array $row) => app(ClickHouse::class)->insert($table, [[
        'environment_uuid' => $environment->uuid, 'group_hash' => md5('1'), 'execution_id' => $id,
        'timestamp' => now()->format('Y-m-d H:i:s.u'), ...$row,
    ]], Str::uuid7().":{$table}");
    $insert($own, 'query_events', ['sql' => 'select 1']);
    $insert($other, 'command_events', ['name' => 'secret']);

    $events = app(ListGroupEventsAction::class)(
        EventScope::forEnvironment($own), new QueryDefinition, md5('1'),
        new TableQueryDto(Period::Day->window(30), search: '', sort: 'time', descending: true, page: 1),
    );

    expect($events['rows'][0]['execution'])->toBe(['id' => $id, 'type' => null, 'name' => null]);
});

it('links a queued job with its attempts within one environment only, also when another has the same ids', function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    [$own, $other] = Environment::factory()->count(2)->create();
    [$job, $queuing] = [(string) Str::uuid(), (string) Str::uuid7(now())];
    $moment = (int) now()->getPreciseTimestamp(6);
    $insert = fn (Environment $environment, string $table, array $row) => app(ClickHouse::class)->insert($table, [[
        'environment_uuid' => $environment->uuid, 'group_hash' => md5('1'), 'timestamp' => now()->format('Y-m-d H:i:s.u'), ...$row,
    ]], Str::uuid7().":{$table}");
    $read = fn (Environment $environment): array => [
        app(FindJobAttemptsAction::class)(
            EventScope::forEnvironment($environment), [['job_id' => $job, 'group' => md5('1'), 'moment' => $moment]],
        )[$job]['total'],
        app(FindQueuingExecutionAction::class)(EventScope::forEnvironment($environment), $job, md5('1'), $moment),
    ];

    foreach ([1, 2] as $ignored) {
        $insert($other, 'job_attempt_events', ['job_id' => $job, 'execution_id' => (string) Str::uuid7(now())]);
    }
    $insert($other, 'queued_job_events', ['job_id' => $job, 'execution_id' => $queuing]);
    $insert($other, 'command_events', ['execution_id' => $queuing, 'name' => 'secret']);
    expect($read($own))->toBe([0, null])
        ->and($read($other))->toBe([2, ['id' => $queuing, 'type' => 'command', 'name' => 'secret']]);

    // Queued by the same execution, whose record only the other one has.
    $insert($own, 'job_attempt_events', ['job_id' => $job, 'execution_id' => (string) Str::uuid7(now())]);
    $insert($own, 'queued_job_events', ['job_id' => $job, 'execution_id' => $queuing]);
    expect($read($own))->toBe([1, ['id' => $queuing, 'type' => null, 'name' => null]]);
});

it('says what ran an event, what an execution ran and where an exception came from in one environment only', function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    [$own, $other] = Environment::factory()->count(2)->create();
    $execution = (string) Str::uuid7(now());
    $window = Period::Day->window(30);
    // The same group, execution, name and moment in both.
    $store = function (Environment $environment, string $mark, int $count) use ($execution): void {
        $insert = fn (string $table, array $row, int $count = 1) => app(ClickHouse::class)->insert($table, array_fill(0, $count, [
            'environment_uuid' => $environment->uuid, 'group_hash' => md5('1'), 'execution_id' => $execution,
            'timestamp' => now()->format('Y-m-d H:i:s.u'), ...$row,
        ]), Str::uuid7().":{$table}");
        $ran = ['execution_type' => 'command', 'execution_name' => 'orders:export', 'duration' => $count];
        $insert('command_events', ['name' => 'orders:export', 'group_hash' => md5($mark)]);
        $insert('query_events', [...$ran, 'sql' => $mark], $count);
        $insert('outgoing_request_events', [...$ran, 'host' => $mark], $count);
        $insert('exception_events', [...$ran, 'frames' => json_encode([['file' => $mark, 'line' => 1, 'class' => '', 'function' => '']])], $count);
    };
    $read = function (Environment $environment, string $mark) use ($execution, $window): array {
        $scope = EventScope::forEnvironment($environment);
        $callers = app(ListCallersAction::class);
        $work = app(ListWorkAction::class);

        return [
            $callers($scope, new QueryDefinition, md5('1'), $window),
            $callers($scope, new ExceptionDefinition, md5('1'), $window),
            $work($scope, new CommandDefinition, md5($mark), $window, ListWorkAction::QUERIES),
            $work($scope, new CommandDefinition, md5($mark), $window, ListWorkAction::OUTGOING_REQUESTS),
            app(FindExceptionAction::class)($scope, md5('1'), $execution, (int) now()->getPreciseTimestamp(6))['frames'],
        ];
    };
    $none = ['rows' => [], 'total' => 0];

    $store($other, 'other', 3);
    expect($read($own, 'other'))->toBe([$none, $none, $none, $none, []]);

    // The same command, so that its group is known in both.
    $store($own, 'own', 2);
    [$queries, $exceptions, $ranQueries, $ranRequests, $frames] = $read($own, 'own');

    expect($queries)->toBe(['rows' => [[
        'type' => 'command', 'name' => 'orders:export', 'total' => 2, 'total_time' => 4, 'average' => 2, 'group' => md5('own'),
    ]], 'total' => 1])
        ->and($exceptions['rows'][0])->toMatchArray(['total' => 2, 'group' => md5('own')])
        ->and($ranQueries)->toBe(['rows' => [[
            'group' => md5('1'), 'label' => 'own', 'is_label_cut' => false, 'detail' => '', 'total' => 2, 'total_time' => 4, 'average' => 2,
        ]], 'total' => 1])
        ->and($ranRequests['rows'][0])->toMatchArray(['label' => 'own', 'total' => 2])
        ->and($frames[0]['file'])->toBe('own')
        ->and($read($other, 'other')[0]['rows'][0])->toMatchArray(['total' => 3, 'group' => md5('other')]);
});

it('finds a log line in one environment only, also when another has one at the same moment', function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    [$own, $other] = Environment::factory()->count(2)->create();
    $execution = (string) Str::uuid7(now());
    $store = fn (Environment $environment, string $message) => app(ClickHouse::class)->insert('log_events', [[
        'environment_uuid' => $environment->uuid, 'execution_id' => $execution, 'message' => $message,
        'timestamp' => now()->format('Y-m-d H:i:s.u'),
    ]], Str::uuid7().':log_events');
    $read = fn (Environment $environment, int $position = 0): ?string => app(FindLogLineAction::class)(
        EventScope::forEnvironment($environment),
        ExecutionIdDto::from($execution),
        OpenLineDto::from(OpenLineDto::idOf('log', (int) now()->getPreciseTimestamp(6), $position)),
    )['message'] ?? null;

    $store($other, 'other');
    expect($read($own))->toBeNull()->and($read($other))->toBe('other');

    $store($own, 'own');
    expect($read($own))->toBe('own')->and($read($own, 1))->toBeNull()->and($read($other, 1))->toBeNull();
});

it('finds a query or outgoing request in one environment only, also when another has one at the same moment', function (string $kind, string $table, string $name): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    [$own, $other] = Environment::factory()->count(2)->create();
    $execution = (string) Str::uuid7(now());
    $store = fn (Environment $environment, string $mark) => app(ClickHouse::class)->insert($table, [[
        'environment_uuid' => $environment->uuid, 'group_hash' => md5('1'), 'execution_id' => $execution, $name => $mark,
        'timestamp' => now()->format('Y-m-d H:i:s.u'),
    ]], Str::uuid7().":{$table}");
    $read = fn (Environment $environment, int $position = 0): ?string => app(FindExecutionEventAction::class)(
        EventScope::forEnvironment($environment),
        ExecutionIdDto::from($execution),
        OpenLineDto::from(OpenLineDto::idOf($kind, (int) now()->getPreciseTimestamp(6), $position)),
    )[$name] ?? null;

    $store($other, 'other');
    expect($read($own))->toBeNull()->and($read($other))->toBe('other');

    $store($own, 'own');
    expect($read($own))->toBe('own')->and($read($own, 1))->toBeNull()->and($read($other, 1))->toBeNull();
})->with([['query', 'query_events', 'sql'], ['outgoing_request', 'outgoing_request_events', 'host']]);

it('reads a user of one environment only, also when another has the same id', function (Period $period): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    [$own, $other] = Environment::factory()->count(2)->create();
    $store = function (Environment $environment, string $mark, int $count): void {
        $insert = fn (string $table, array $row, int $count = 1) => app(ClickHouse::class)->insert($table, array_fill(0, $count, [
            'environment_uuid' => $environment->uuid, 'timestamp' => now()->format('Y-m-d H:i:s.u'), ...$row,
        ]), Str::uuid7().":{$table}");
        $event = ['group_hash' => md5('1'), 'execution_id' => 'execution', 'user' => '7'];
        $insert('request_events', [...$event, 'method' => 'GET', 'path' => $mark], $count);
        $insert('exception_events', [...$event, 'class' => $mark], $count + 1);
        $insert('user_details', ['user_id' => '7', 'name' => $mark, 'username' => "{$mark}@example.com"]);
    };
    $read = function (Environment $environment) use ($period): array {
        $scope = EventScope::forEnvironment($environment);
        $list = fn (string $table): array => app(ListUserEventsAction::class)($scope, $table, md5('7'), '7', $period->window(30));
        [$requests, $exceptions] = [$list(ListUserEventsAction::REQUESTS), $list(ListUserEventsAction::EXCEPTIONS)];

        return [
            app(FindUserAction::class)($scope, md5('7')),
            array_column($requests['rows'], 'label'), $requests['total'],
            array_column($exceptions['rows'], 'label'), $exceptions['total'],
        ];
    };

    $store($other, 'other', 3);
    expect($read($own))->toBe([null, [], 0, [], 0]);

    $store($own, 'own', 1);
    expect($read($own))->toBe([
        ['id' => '7', 'name' => 'own', 'username' => 'own@example.com'], ['GET own'], 1, ['own', 'own'], 2,
    ])
        ->and($read($other))->toBe([
            ['id' => '7', 'name' => 'other', 'username' => 'other@example.com'],
            array_fill(0, 3, 'GET other'), 3, array_fill(0, 4, 'other'), 4,
        ]);
})->with([Period::Hour, Period::Day]);

it('proves this for every definition', function (): void {
    $defined = array_map(
        fn (string $path): string => 'App\\Services\\ClickHouse\\Definitions\\'.basename($path, '.php'),
        glob(app_path('Services/ClickHouse/Definitions/*.php')),
    );

    expect(array_map(fn (array $case): string => $case[0]::class, array_values(eventDefinitions())))
        ->toEqualCanonicalizing(array_values(array_diff($defined, [EventDefinition::class, HasGroupPage::class, RunsWork::class])));
});

it('names a group only from the events of its own environment', function (EventDefinition&HasGroupPage $definition, array $tables): void {
    [$own, $other] = Environment::factory()->count(2)->create();
    storeEventGroups($other->uuid, $tables, [1 => 1], fn (): DateTimeInterface => now());
    $find = fn (Environment $environment): ?array => app(FindGroupAction::class)(EventScope::forEnvironment($environment), $definition, md5('1'));

    expect($find($other))->not->toBeNull()->and($find($own))->toBeNull();
})->with('definitions with a group page');

it('reads the events of the teams that a user is in now', function (): void {
    $user = User::factory()->create();
    [$first, $second] = Team::factory(2)->withMember($user)->create();
    // A team without environments changes nothing.
    Team::factory()->withMember($user)->create();
    $foreign = Team::factory()->withMember(User::factory()->create())->create();
    $row = fn (Environment $environment): array => [
        'environment_uuid' => $environment->uuid, 'batch_id' => (string) Str::uuid7(), 'event_count' => 1,
        'received_at' => now()->format('Y-m-d H:i:s.v'),
    ];
    $own = [
        ...Environment::factory(2)->for($first)->create()->pluck('uuid'),
        ...Environment::factory(1)->for($second)->create()->pluck('uuid'),
    ];
    Environment::factory()->for($foreign)->create();
    app(ClickHouse::class)->insert('ingest_receipts', Environment::all()->map($row), Str::uuid7().':ingest_receipts');

    $read = fn (User $user): array => array_column(app(ClickHouse::class)->select(
        TeamEnvironmentsScope::forUser($user), 'ingest_receipts', ['toString(environment_uuid) AS uuid'], '',
    ), 'uuid');

    expect($read($user))->toEqualCanonicalizing($own);

    $second->users()->detach($user);

    expect($read($user))->toEqualCanonicalizing(array_slice($own, 0, 2))
        ->and($read(User::factory()->create()))->toBe([]);
});
