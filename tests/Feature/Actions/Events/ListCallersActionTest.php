<?php

declare(strict_types=1);

use App\Actions\Events\ListCallersAction;
use App\Enums\Period;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\Definitions\QueryDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();
    $this->list = fn (HasGroupPage $definition): array => app(ListCallersAction::class)(
        EventScope::forEnvironment($this->environment), $definition, md5('1'), Period::Day->window(30),
    );
    $this->insert = fn (string $table, array $rows) => app(ClickHouse::class)->insert($table, array_map(fn (array $row): array => [
        'environment_uuid' => $this->environment->uuid,
        'group_hash' => md5('1'),
        'timestamp' => now()->format('Y-m-d H:i:s.u'),
        ...$row,
    ], $rows), Str::uuid7().":{$table}");
    $this->table = fn (HasGroupPage $definition): string => Str::before($definition->eventTable(), ' ');
});

dataset('events that something else ran', fn (): array => array_filter(
    eventDefinitions(),
    fn (array $case): bool => $case[0] instanceof HasGroupPage && $case[0]->isRunByOther(),
));

it('counts the events of each caller, the longest first', function (HasGroupPage $definition): void {
    $ids = array_map(fn (int $seconds): string => (string) Str::uuid7(now()->subSeconds($seconds)), range(0, 3));
    $by = fn (string $type, string $name, int $duration, int $ago, string $id = ''): array => [
        'execution_type' => $type, 'execution_name' => $name, 'duration' => $duration, 'execution_id' => $id,
        'timestamp' => now()->subSeconds($ago)->format('Y-m-d H:i:s.u'),
    ];
    ($this->insert)(($this->table)($definition), [
        $by('job', 'App\Jobs\Import', 100, 9, $ids[0]),
        // Still running, so without a record of its own.
        $by('job', 'App\Jobs\Import', 301, 1, $ids[1]),
        $by('request', 'GET /orders/{order}', 30, 5, $ids[2]),
        // A request without a route, and events of an older beacon.
        $by('request', '', 20, 5, $ids[3]),
        $by('', '', 5, 5), $by('', '', 6, 6), $by('', '', 7, 7),
        // Outside the period, and of another group.
        $by('command', 'orders:old', 900, 86_400 * 2),
        [...$by('command', 'orders:other', 900, 1), 'group_hash' => md5('2')],
    ]);
    ($this->insert)('job_attempt_events', [['execution_id' => $ids[0], 'class' => 'App\Jobs\Import', 'group_hash' => md5('import')]]);
    ($this->insert)('request_events', [
        ['execution_id' => $ids[2], 'method' => 'GET', 'path' => '/orders/{order}', 'group_hash' => md5('orders')],
        ['execution_id' => $ids[3], 'method' => 'GET', 'path' => '', 'group_hash' => md5('no route')],
    ]);
    $isTimed = isset($definition->eventColumns()['duration']);
    $row = fn (string $type, string $name, int $total, int $time, int $average, ?string $group = null): array => [
        'type' => $type, 'name' => $name, 'total' => $total,
        'total_time' => $isTimed ? $time : null, 'average' => $isTimed ? $average : null, 'group' => $group,
    ];
    $rows = [
        $row('job', 'App\Jobs\Import', 2, 401, 200, md5('import')),
        $row('request', 'GET /orders/{order}', 1, 30, 30, md5('orders')),
        $row('request', '', 1, 20, 20),
        $row('', '', 3, 18, 6),
    ];

    // Without durations the number decides, and then the name.
    expect(($this->list)($definition))->toBe([
        'rows' => $isTimed ? $rows : [$rows[3], $rows[0], $rows[2], $rows[1]],
        'total' => 4,
    ]);
})->with('events that something else ran');

it('leads to the group through the latest execution when the earliest has no record of its kind', function (): void {
    $ids = array_map(fn (): string => (string) Str::uuid7(now()), range(1, 4));
    $at = fn (int $ago): string => now()->subSeconds($ago)->format('Y-m-d H:i:s.u');
    ($this->insert)('query_events', [
        // The first one was killed, so only what it ran is known.
        ['execution_type' => 'job', 'execution_name' => 'A', 'execution_id' => $ids[0], 'timestamp' => $at(9)],
        ['execution_type' => 'job', 'execution_name' => 'A', 'execution_id' => $ids[1], 'timestamp' => $at(1)],
        ['execution_type' => 'job', 'execution_name' => 'B', 'execution_id' => $ids[2], 'timestamp' => $at(9)],
        ['execution_type' => 'job', 'execution_name' => 'B', 'execution_id' => $ids[3], 'timestamp' => $at(1)],
    ]);
    ($this->insert)('job_attempt_events', [
        ['execution_id' => $ids[1], 'class' => 'A', 'group_hash' => md5('a')],
        ['execution_id' => $ids[3], 'class' => 'B', 'group_hash' => md5('b')],
    ]);
    ($this->insert)('command_events', [['execution_id' => $ids[2], 'name' => 'B', 'group_hash' => md5('command')]]);

    expect(array_column(($this->list)(new QueryDefinition)['rows'], 'group', 'name'))->toBe(['A' => md5('a'), 'B' => md5('b')]);
});

it('leads nowhere when the execution has no record, or is something else', function (): void {
    [$missing, $other] = [(string) Str::uuid7(now()), (string) Str::uuid7(now())];
    ($this->insert)('query_events', [
        ['execution_type' => 'job', 'execution_name' => 'A', 'execution_id' => $missing],
        ['execution_type' => 'job', 'execution_name' => 'B', 'execution_id' => $other],
        ['execution_type' => 'job', 'execution_name' => 'C', 'execution_id' => 'not an id'],
    ]);
    ($this->insert)('command_events', [['execution_id' => $other, 'name' => 'B']]);

    expect(array_column(($this->list)(new QueryDefinition)['rows'], 'group', 'name'))->toBe(['A' => null, 'B' => null, 'C' => null]);
});

it('lists the first 20 and says how many there are', function (): void {
    ($this->insert)('query_events', array_map(fn (int $number): array => [
        'execution_type' => 'command', 'execution_name' => "orders:{$number}", 'duration' => $number,
    ], range(1, 21)));

    $callers = ($this->list)(new QueryDefinition);

    expect($callers['total'])->toBe(21)
        ->and(array_column($callers['rows'], 'name'))->toBe(array_map(fn (int $number): string => "orders:{$number}", range(21, 2)));
});

it('has nothing without events', function (): void {
    expect(($this->list)(new QueryDefinition))->toBe(['rows' => [], 'total' => 0]);
});
