<?php

declare(strict_types=1);

use App\Actions\Events\FindQueuingExecutionAction;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();
    $this->job = (string) Str::uuid();
    $this->store = fn (string $table, string $id, array $columns, ?CarbonInterface $time = null) => app(ClickHouse::class)->insert($table, [[
        'environment_uuid' => $this->environment->uuid, 'group_hash' => md5('1'), 'execution_id' => $id,
        'timestamp' => ($time ?? now())->format('Y-m-d H:i:s.u'), ...$columns,
    ]], Str::uuid7().":{$table}");
    // Of an attempt that starts now.
    $this->find = fn (?string $job = null): ?array => app(FindQueuingExecutionAction::class)(
        EventScope::forEnvironment($this->environment), $job ?? $this->job, md5('1'), (int) now()->getPreciseTimestamp(6),
    );
});

it('knows what queued a job', function (string $table, array $columns, string $type, string $name): void {
    $id = (string) Str::uuid7(now());
    ($this->store)('queued_job_events', $id, ['job_id' => $this->job]);
    ($this->store)($table, $id, $columns);
    // Another job, and the same id in another group.
    ($this->store)('queued_job_events', (string) Str::uuid7(now()), ['job_id' => (string) Str::uuid()], now()->subHour());
    ($this->store)('queued_job_events', (string) Str::uuid7(now()), ['job_id' => $this->job, 'group_hash' => md5('2')], now()->subHour());

    expect(($this->find)())->toBe(['id' => $id, 'type' => $type, 'name' => $name]);
})->with([
    'request' => ['request_events', ['method' => 'POST', 'path' => '/checkout'], 'request', 'POST /checkout'],
    'job' => ['job_attempt_events', ['class' => 'App\Jobs\Import'], 'job', 'App\Jobs\Import'],
    'command' => ['command_events', ['name' => 'orders:export'], 'command', 'orders:export'],
    'scheduled task' => ['scheduled_task_events', ['name' => 'orders:export'], 'scheduled_task', 'orders:export'],
]);

it('leads to what queued a job before that has a record of its own', function (): void {
    ($this->store)('queued_job_events', $id = (string) Str::uuid7(now()), ['job_id' => $this->job]);

    expect(($this->find)())->toBe(['id' => $id, 'type' => null, 'name' => null]);
});

it('has nothing when no queued job is stored', function (): void {
    expect(($this->find)())->toBeNull();
});

it('has nothing when the stored execution id leads nowhere', function (string $kind): void {
    ($this->store)('queued_job_events', match ($kind) {
        'empty' => '',
        'another version' => (string) Str::uuid(),
        'of a time for which nothing is stored' => (string) Str::uuid7(now()->subDays(93)),
    }, ['job_id' => $this->job]);

    expect(($this->find)())->toBeNull();
})->with(['empty', 'another version', 'of a time for which nothing is stored']);

it('looks for 30 days before the attempt, and a day after', function (string $when, bool $isFound): void {
    $time = now()->modify($when);
    ($this->store)('queued_job_events', (string) Str::uuid7($time), ['job_id' => $this->job], $time);

    expect(($this->find)() !== null)->toBe($isFound);
})->with([
    'within 30 days' => ['-30 days +1 minute', true],
    'earlier' => ['-30 days -1 minute', false],
    'by a clock that is ahead' => ['+12 hours', true],
    'more than a day later' => ['+1 day +1 minute', false],
]);

it('reads through the whole primary key', function (): void {
    ($this->store)('queued_job_events', (string) Str::uuid7(now()), ['job_id' => $this->job]);
    $condition = (new ReflectionClassConstant(FindQueuingExecutionAction::class, 'CONDITION'))->getValue();

    $explained = implode("\n", array_column($this->clickHouseRows(
        "EXPLAIN indexes = 1 SELECT r.execution_id FROM queued_job_events AS r WHERE environment_uuid = '{$this->environment->uuid}' ".strtr($condition, [
            '{group:String}' => "'".md5('1')."'",
            '{job:String}' => "'{$this->job}'",
            "{from:DateTime('UTC')}" => 'toDateTime('.now()->subDays(30)->getTimestamp().')',
            "{until:DateTime('UTC')}" => 'toDateTime('.now()->addDay()->getTimestamp().')',
        ]),
    ), 'explain'));

    expect($explained)->toMatch('/PrimaryKey[\s│]+Keys:[\s│]+environment_uuid[\s│]+group_hash[\s│]+timestamp/u');
});

it('reads nothing without a usable job id, and fails when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    expect(($this->find)(''))->toBeNull()
        ->and(($this->find)('7'))->toBeNull()
        ->and(fn (): ?array => ($this->find)())->toThrow(ClickHouseException::class);
});
