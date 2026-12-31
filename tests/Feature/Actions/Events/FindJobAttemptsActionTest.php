<?php

declare(strict_types=1);

use App\Actions\Events\FindJobAttemptsAction;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();
    $this->moment = fn (CarbonInterface $time): int => (int) $time->getPreciseTimestamp(6);
    // Stores one attempt for each row, and gives their execution ids.
    $this->store = function (array ...$rows): array {
        $ids = array_map(fn (array $row): string => $row['execution_id'] ?? (string) Str::uuid7($row['time'] ?? now()), $rows);
        app(ClickHouse::class)->insert('job_attempt_events', array_map(fn (array $row, string $id): array => [
            'environment_uuid' => $this->environment->uuid, 'group_hash' => md5('1'), 'execution_id' => $id, 'outcome' => 'processed',
            'timestamp' => ($row['time'] ?? now())->format('Y-m-d H:i:s.u'),
            ...array_diff_key($row, ['time' => 0]),
        ], $rows, $ids), Str::uuid7().':job_attempt_events');

        return $ids;
    };
    $this->find = fn (string|array $jobs, ?CarbonInterface $queued = null): array => app(FindJobAttemptsAction::class)(
        EventScope::forEnvironment($this->environment),
        array_map(fn (string $job): array => ['job_id' => $job, 'group' => md5('1'), 'moment' => ($this->moment)($queued ?? now())], (array) $jobs),
    );
    $this->job = (string) Str::uuid();
});

it('finds the attempts of each job, the latest first', function (): void {
    [$second, $third] = [(string) Str::uuid(), (string) Str::uuid()];
    $times = [now()->addSecond(), now()->addMicroseconds(1_000_001), now()->addSeconds(9)];
    $ids = ($this->store)(
        ['job_id' => $this->job, 'outcome' => 'released', 'attempt' => 1, 'time' => $times[0]],
        ['job_id' => $second, 'outcome' => 'failed', 'time' => $times[1]],
        ['job_id' => $this->job, 'time' => $times[2]],
        // Another class or queue.
        ['job_id' => $this->job, 'group_hash' => md5('2')],
    );

    expect(($this->find)([$this->job, $second, $third]))->toEqual([
        $this->job => ['total' => 2, 'rows' => [
            ['id' => $ids[2], 'outcome' => 'processed', 'attempt' => null, 'moment' => ($this->moment)($times[2])],
            ['id' => $ids[0], 'outcome' => 'released', 'attempt' => 1, 'moment' => ($this->moment)($times[0])],
        ]],
        $second => ['total' => 1, 'rows' => [['id' => $ids[1], 'outcome' => 'failed', 'attempt' => null, 'moment' => ($this->moment)($times[1])]]],
        $third => ['total' => 0, 'rows' => []],
    ]);
});

it('looks for 30 days after a job was queued, and a day before', function (): void {
    $ids = ($this->store)(
        ['job_id' => $this->job, 'time' => now()->subHours(12)],
        ['job_id' => $this->job, 'time' => now()->subDays(1)->subSecond()],
    );

    expect(array_column(($this->find)($this->job)[$this->job]['rows'], 'id'))->toBe([$ids[0]]);

    // The same with a job that was queued a month ago, because nothing is kept of the future.
    $late = (string) Str::uuid();
    $queued = now()->subDays(31);
    $ids = ($this->store)(['job_id' => $late, 'time' => $queued->copy()->addDays(29)], ['job_id' => $late, 'time' => now()]);

    expect(array_column(($this->find)($late, $queued)[$late]['rows'], 'id'))->toBe([$ids[0]]);
});

it('shows an attempt once that is stored twice', function (): void {
    $attempt = ['job_id' => $this->job, 'execution_id' => (string) Str::uuid7(now())];
    ($this->store)($attempt);
    ($this->store)($attempt);

    expect(($this->find)($this->job)[$this->job])->toMatchArray(['total' => 1])->rows->toHaveCount(1);
});

it('lists the latest 20 attempts, and says how many there are', function (): void {
    $ids = ($this->store)(...array_map(
        fn (int $second): array => ['job_id' => $this->job, 'time' => now()->addSeconds($second)], range(0, 20),
    ));

    $found = ($this->find)($this->job)[$this->job];

    expect($found['total'])->toBe(21)->and(array_column($found['rows'], 'id'))->toBe(array_reverse(array_slice($ids, 1)));
});

it('has no id for an attempt whose id leads nowhere', function (): void {
    ($this->store)(['job_id' => $this->job, 'execution_id' => 'execution']);

    expect(($this->find)($this->job)[$this->job]['rows'][0])->toMatchArray(['id' => null, 'outcome' => 'processed']);
});

it('asks for 500 jobs in one read', function (): void {
    $jobs = array_map(fn (): string => (string) Str::uuid(), range(1, 500));
    ($this->store)(...array_map(fn (string $job): array => ['job_id' => $job], $jobs));

    $found = ($this->find)($jobs);

    expect(array_keys($found))->toEqualCanonicalizing($jobs)
        ->and(array_sum(array_column($found, 'total')))->toBe(500);
});

it('reads through the whole primary key', function (): void {
    ($this->store)(['job_id' => $this->job]);
    $table = (new ReflectionClassConstant(FindJobAttemptsAction::class, 'ATTEMPTS'))->getValue();

    $explained = implode("\n", array_column($this->clickHouseRows('EXPLAIN indexes = 1 SELECT * FROM '.strtr($table, [
        '{environment_uuid:UUID}' => "'{$this->environment->uuid}'",
        '{groups:Array(String)}' => "['".md5('1')."']",
        '{jobs:Array(String)}' => "['{$this->job}']",
        "{from:DateTime('UTC')}" => 'toDateTime('.now()->subDay()->getTimestamp().')',
        "{until:DateTime('UTC')}" => 'toDateTime('.now()->addDays(30)->getTimestamp().')',
    ])), 'explain'));

    expect($explained)->toMatch('/PrimaryKey[\s│]+Keys:[\s│]+environment_uuid[\s│]+group_hash[\s│]+timestamp/u');
});

it('reads nothing without a usable job id, and fails when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    expect(($this->find)([]))->toBe([])
        ->and(($this->find)(['', '7', 'abc']))->toBe([])
        ->and(fn (): array => ($this->find)($this->job))->toThrow(ClickHouseException::class);
});
