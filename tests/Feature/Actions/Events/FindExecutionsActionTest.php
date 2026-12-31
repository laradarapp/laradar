<?php

declare(strict_types=1);

use App\Actions\Events\FindExecutionsAction;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();
    $this->id = fn (?CarbonInterface $time = null): string => (string) Str::uuid7($time ?? now());
    $this->store = fn (string $table, string $id, array $columns, ?CarbonInterface $time = null) => app(ClickHouse::class)->insert($table, [[
        'environment_uuid' => $this->environment->uuid,
        'group_hash' => md5('1'),
        'execution_id' => $id,
        'timestamp' => ($time ?? now())->format('Y-m-d H:i:s.u'),
        ...$columns,
    ]], Str::uuid7().":{$table}");
    $this->find = fn (string ...$ids): array => app(FindExecutionsAction::class)(EventScope::forEnvironment($this->environment), $ids);
});

it('knows what each type of execution was', function (string $table, array $columns, array $shown): void {
    $id = ($this->id)();
    ($this->store)($table, $id, $columns, now()->addMicroseconds(123_456));

    expect(($this->find)($id))->toBe([$id => [
        'id' => $id, 'type' => null, 'name' => null, 'result' => null,
        'moment' => now()->getTimestamp() * 1_000_000 + 123_456,
        'duration' => 48_213, 'group' => md5('1'), 'user' => '', 'queue' => '', 'job_id' => '', 'attempt' => 0, 'expression' => '', 'server' => '',
        ...$shown,
    ]]);
})->with([
    'request' => [
        'request_events',
        ['method' => 'POST', 'domain' => 'api.example.com', 'path' => '/checkout', 'status' => 422, 'user' => '7', 'duration' => 48_213, 'server' => 'web-1'],
        ['type' => 'request', 'name' => 'POST api.example.com/checkout', 'result' => '422', 'user' => '7', 'server' => 'web-1'],
    ],
    'request without a route' => [
        'request_events',
        ['method' => 'GET', 'domain' => '', 'path' => '', 'status' => 404, 'duration' => 0],
        ['type' => 'request', 'name' => 'GET', 'result' => '404', 'duration' => 0],
    ],
    'job attempt' => [
        'job_attempt_events',
        ['class' => 'App\Jobs\Charge', 'queue' => 'payments', 'job_id' => 'abc', 'outcome' => 'released', 'duration' => 48_213, 'attempt' => 3, 'server' => 'worker-1'],
        ['type' => 'job', 'name' => 'App\Jobs\Charge', 'result' => 'released', 'queue' => 'payments', 'job_id' => 'abc', 'attempt' => 3, 'server' => 'worker-1'],
    ],
    'command' => [
        'command_events',
        ['name' => 'orders:export', 'outcome' => 'failed', 'duration' => 48_213, 'server' => 'cli'],
        ['type' => 'command', 'name' => 'orders:export', 'result' => 'failed', 'server' => 'cli'],
    ],
    'scheduled task' => [
        'scheduled_task_events',
        ['name' => 'orders:export', 'expression' => '0 3 * * *', 'outcome' => 'processed', 'is_timed' => 1, 'duration' => 0, 'server' => 'cron'],
        ['type' => 'scheduled_task', 'name' => 'orders:export', 'result' => 'processed', 'duration' => 0, 'expression' => '0 3 * * *', 'server' => 'cron'],
    ],
    'scheduled task that was skipped' => [
        'scheduled_task_events',
        ['name' => 'orders:export', 'expression' => '0 3 * * *', 'outcome' => 'skipped', 'is_timed' => 0, 'duration' => 0],
        ['type' => 'scheduled_task', 'name' => 'orders:export', 'result' => 'skipped', 'duration' => null, 'expression' => '0 3 * * *'],
    ],
]);

it('finds several at once, of different types and days', function (): void {
    $times = [now(), now()->subDays(9), now()->subDays(20)];
    [$request, $command, $task] = array_map($this->id, $times);
    ($this->store)('request_events', $request, ['method' => 'GET', 'path' => '/'], $times[0]);
    ($this->store)('command_events', $command, ['name' => 'a'], $times[1]);
    ($this->store)('scheduled_task_events', $task, ['name' => 'b'], $times[2]);

    // Of one there is no record, and the last is not even an id.
    $found = ($this->find)($request, $command, $task, ($this->id)(), 'execution');

    expect(array_map(fn (array $execution): string => $execution['type'], $found))
        ->toEqual([$request => 'request', $command => 'command', $task => 'scheduled_task']);
});

it('finds what is stored on the day before or after that of its id', function (): void {
    $midnight = now()->startOfDay();
    // The id of a request is mostly made after its response.
    $late = ($this->id)($midnight->copy()->addSecond());
    ($this->store)('request_events', $late, ['method' => 'GET', 'path' => '/'], $midnight->copy()->subSecond());
    // A task in the background is stored with the time of its end.
    $long = ($this->id)($midnight->copy()->subHours(3));
    ($this->store)('scheduled_task_events', $long, ['name' => 'a', 'outcome' => 'processed'], $midnight->copy()->addHours(3));

    expect(array_keys(($this->find)($late, $long)))->toEqualCanonicalizing([$late, $long]);
});

it('shows a record once that is stored twice', function (): void {
    $id = ($this->id)();
    ($this->store)('command_events', $id, ['name' => 'a']);
    ($this->store)('command_events', $id, ['name' => 'a']);

    expect(($this->find)($id))->toHaveCount(1);
});

it('reads nothing without an id for which something can be stored', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);
    $id = ($this->id)();

    expect(($this->find)())->toBe([])
        ->and(($this->find)(
            'execution', strtoupper($id), "{$id}\n", (string) Str::uuid(), ($this->id)(now()->subDays(93)), ($this->id)(now()->addDays(3)),
        ))->toBe([])
        ->and(fn (): array => ($this->find)($id))->toThrow(ClickHouseException::class)
        ->and(fn (): array => ($this->find)(($this->id)(now()->subDays(91))))->toThrow(ClickHouseException::class);
});
