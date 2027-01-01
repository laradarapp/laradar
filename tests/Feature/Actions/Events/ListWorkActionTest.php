<?php

declare(strict_types=1);

use App\Actions\Events\ListWorkAction;
use App\Enums\Period;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\CommandDefinition;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\JobDefinition;
use App\Services\ClickHouse\Definitions\RequestDefinition;
use App\Services\ClickHouse\Definitions\RunsWork;
use App\Services\ClickHouse\Definitions\ScheduledTaskDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();
    $this->list = fn (EventDefinition&RunsWork $definition, string $table = ListWorkAction::QUERIES, string $group = '1'): array => app(ListWorkAction::class)(
        EventScope::forEnvironment($this->environment), $definition, md5($group), Period::Day->window(30), $table,
    );
    $this->insert = fn (string $table, array ...$rows) => app(ClickHouse::class)->insert($table, array_map(fn (array $row): array => [
        'environment_uuid' => $this->environment->uuid,
        'timestamp' => now()->format('Y-m-d H:i:s.u'),
        ...$row,
    ], $rows), Str::uuid7().":{$table}");
});

dataset('executions with a group', [
    'a request' => [new RequestDefinition, 'request_events', ['method' => 'GET', 'domain' => 'api.example.com', 'path' => '/orders/{order}'], 'GET /orders/{order}'],
    'a request without a route' => [new RequestDefinition, 'request_events', ['method' => 'GET', 'path' => ''], ''],
    'a job' => [new JobDefinition, 'job_attempt_events', ['class' => 'App\Jobs\Import', 'queue' => 'high', 'outcome' => 'processed'], 'App\Jobs\Import'],
    'a command' => [new CommandDefinition, 'command_events', ['name' => 'orders:export'], 'orders:export'],
    'a task' => [new ScheduledTaskDefinition, 'scheduled_task_events', ['name' => 'A "task" isn\'t \n\ {name:String} é', 'expression' => '* * * * *', 'is_timed' => 1], 'A "task" isn\'t \n\ {name:String} é'],
]);

it('lists what an execution ran, the longest first', function (EventDefinition&RunsWork $definition, string $table, array $execution, string $name): void {
    ($this->insert)($table, [...$execution, 'group_hash' => md5('1')]);
    $ran = ['execution_type' => $definition->executionType(), 'execution_name' => $name];
    $query = fn (string $sql, int $duration, array $changes = []): array => [
        ...$ran, 'group_hash' => md5($sql), 'sql' => $sql, 'connection' => 'pgsql', 'duration' => $duration, ...$changes,
    ];
    ($this->insert)(
        'query_events',
        $query('select 1', 10), $query('select 1', 21), $query('select 2', 500),
        // Of something else, or outside the period.
        $query('select 3', 900, ['execution_name' => "{$name}x"]),
        $query('select 4', 900, ['execution_type' => 'other']),
        $query('select 5', 900, ['execution_type' => '', 'execution_name' => '']),
        $query('select 1', 900, ['timestamp' => now()->subDays(2)->format('Y-m-d H:i:s.u')]),
    );
    ($this->insert)('outgoing_request_events', [...$ran, 'group_hash' => md5('host'), 'host' => 'api.stripe.com', 'duration' => 7]);

    expect(($this->list)($definition))->toBe(['rows' => [
        ['group' => md5('select 2'), 'label' => 'select 2', 'is_label_cut' => false, 'detail' => 'pgsql', 'total' => 1, 'total_time' => 500, 'average' => 500],
        ['group' => md5('select 1'), 'label' => 'select 1', 'is_label_cut' => false, 'detail' => 'pgsql', 'total' => 2, 'total_time' => 31, 'average' => 15],
    ], 'total' => 2])
        ->and(($this->list)($definition, ListWorkAction::OUTGOING_REQUESTS))->toBe(['rows' => [
            ['group' => md5('host'), 'label' => 'api.stripe.com', 'is_label_cut' => false, 'detail' => '', 'total' => 1, 'total_time' => 7, 'average' => 7],
        ], 'total' => 1])
        // Nothing is known of this one, and events without a caller must not appear in its place.
        ->and(($this->list)($definition, group: 'unknown'))->toBe(['rows' => [], 'total' => 0]);
})->with('executions with a group');

it('counts all queues of a job on the page of each', function (): void {
    foreach (['high', 'low'] as $queue) {
        ($this->insert)('job_attempt_events', ['class' => 'App\Jobs\Import', 'queue' => $queue, 'outcome' => 'processed', 'group_hash' => md5($queue)]);
        ($this->insert)('query_events', ['execution_type' => 'job', 'execution_name' => 'App\Jobs\Import', 'sql' => 'select 1', 'duration' => 5]);
    }

    expect(($this->list)(new JobDefinition, group: 'high'))->toBe(($this->list)(new JobDefinition, group: 'low'))
        ->and(($this->list)(new JobDefinition, group: 'low')['rows'][0]['total'])->toBe(2);
});

it('lists the first 20, says how many there are and cuts long statements', function (): void {
    ($this->insert)('command_events', ['name' => 'orders:export', 'group_hash' => md5('1')]);
    ($this->insert)('query_events', ...array_map(fn (int $number): array => [
        'execution_type' => 'command', 'execution_name' => 'orders:export', 'group_hash' => md5((string) $number),
        'sql' => sprintf('%02d', $number).str_repeat('é', 1_000), 'duration' => $number,
    ], range(1, 21)));

    $work = ($this->list)(new CommandDefinition);

    expect($work['total'])->toBe(21)
        ->and($work['rows'])->toHaveCount(20)
        ->and($work['rows'][0]['label'])->toBe('21'.str_repeat('é', 498))
        ->and(array_unique(array_column($work['rows'], 'is_label_cut')))->toBe([true])
        ->and($work['rows'][19]['total_time'])->toBe(2);
});

it('does not say that a statement of exactly the shown length is cut', function (): void {
    ($this->insert)('command_events', ['name' => 'orders:export', 'group_hash' => md5('1')]);
    ($this->insert)('query_events', [
        'execution_type' => 'command', 'execution_name' => 'orders:export', 'sql' => str_repeat('é', 500), 'duration' => 1,
    ]);

    expect(($this->list)(new CommandDefinition)['rows'][0])->toMatchArray(['label' => str_repeat('é', 500), 'is_label_cut' => false]);
});

it('finds the work of an execution whose name is longer than events hold', function (int $bytes): void {
    // The last character that fits begins within the limit and ends after it.
    $name = str_repeat('a', 2_099).str_repeat('é', intdiv($bytes - 2_099, 2));
    ($this->insert)('command_events', ['name' => $name, 'group_hash' => md5('1')]);
    ($this->insert)('query_events', [
        'execution_type' => 'command', 'execution_name' => str_repeat('a', 2_099), 'sql' => 'select 1', 'duration' => 5,
    ]);

    expect(array_column(($this->list)(new CommandDefinition)['rows'], 'label'))->toBe(['select 1']);
})->with(['a little longer' => 2_101, 'longer than ClickHouse takes as a parameter' => 200_001]);

it('refuses another table', function (): void {
    ($this->list)(new CommandDefinition, 'cache_events');
})->throws(InvalidArgumentException::class);
