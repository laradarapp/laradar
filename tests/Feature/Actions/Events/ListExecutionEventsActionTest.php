<?php

declare(strict_types=1);

use App\Actions\Events\FindExecutionsAction;
use App\Actions\Events\FindJobAttemptsAction;
use App\Actions\Events\ListExecutionEventsAction;
use App\DTOs\Events\ExecutionIdDto;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();
    $this->id = (string) Str::uuid7(now());
    // Each at a number of microseconds after the start.
    $this->store = fn (string $table, array $rows, ?string $id = null) => app(ClickHouse::class)->insert($table, array_map(fn (array $row): array => [
        'environment_uuid' => $this->environment->uuid,
        ...($table === 'log_events' ? [] : ['group_hash' => md5('1')]),
        'execution_id' => $id ?? $this->id,
        'timestamp' => now()->addMicroseconds($row['at'])->format('Y-m-d H:i:s.u'),
        ...array_diff_key($row, ['at' => 0]),
    ], $rows), Str::uuid7().":{$table}");
    $this->request = fn (int $duration = 200_000) => ($this->store)('request_events', [['at' => 0, 'method' => 'GET', 'path' => '/', 'status' => 200, 'duration' => $duration]]);
    $this->list = function (): array {
        $scope = EventScope::forEnvironment($this->environment);

        return app(ListExecutionEventsAction::class)(
            $scope, ExecutionIdDto::from($this->id), app(FindExecutionsAction::class)($scope, [$this->id])[$this->id] ?? null,
        );
    };
    $this->labels = fn (): array => array_column(($this->list)()['rows'], 'label', 'offset');
});

it('lists every kind of event in the order of time', function (): void {
    ($this->request)();
    ($this->store)('exception_events', [
        ['at' => 8_000, 'class' => 'RuntimeException', 'message' => 'No stock', 'handled' => 0],
        ['at' => 7_000, 'class' => 'LogicException', 'message' => 'Odd', 'handled' => 1],
    ]);
    ($this->store)('log_events', [['at' => 6_000, 'level' => 'warning', 'message' => 'Low stock']]);
    ($this->store)('cache_events', [['at' => 5_000, 'key' => 'cart:1', 'event' => 'hit']]);
    ($this->store)('queued_job_events', [['at' => 4_000, 'class' => 'App\Jobs\Charge', 'queue' => 'payments']]);
    ($this->store)('notification_events', [['at' => 3_000, 'class' => 'App\Notifications\Paid', 'channel' => 'slack', 'duration' => 30]]);
    // The last of these came after the response.
    ($this->store)('mail_events', [['at' => 2_000, 'class' => '', 'duration' => 20], ['at' => 300_000, 'class' => 'App\Mail\Receipt', 'duration' => 21]]);
    ($this->store)('outgoing_request_events', [['at' => 341, 'host' => 'api.example.com', 'status' => 0, 'duration' => 10]]);
    ($this->store)('query_events', [['at' => 340, 'sql' => 'select 1', 'connection' => 'pgsql', 'duration' => 0]]);

    $line = fn (int $offset, string $kind, ?int $duration, string $label, string $detail, bool $hasGroup = true): array => [
        'offset' => $offset, 'kind' => $kind, 'duration' => $duration, 'label' => $label, 'is_label_cut' => false, 'detail' => $detail, 'is_detail_cut' => false, 'group' => $hasGroup ? md5('1') : '',
        // Only of what opens.
        'moment' => in_array($kind, ['exception', 'log', 'query', 'outgoing_request'], true) ? (int) now()->addMicroseconds($offset)->getPreciseTimestamp(6) : null,
        'position' => in_array($kind, ['log', 'query', 'outgoing_request'], true) ? 0 : null, 'attempts' => null,
    ];

    expect(($this->list)())->toBe(['rows' => [
        $line(340, 'query', 0, 'select 1', 'pgsql'),
        $line(341, 'outgoing_request', 10, 'api.example.com', '0'),
        $line(2_000, 'mail', 20, '', ''),
        $line(3_000, 'notification', 30, 'App\Notifications\Paid', 'slack'),
        $line(4_000, 'queued_job', null, 'App\Jobs\Charge', 'payments'),
        $line(5_000, 'cache_event', null, 'cart:1', 'hit'),
        $line(6_000, 'log', null, 'Low stock', 'warning', false),
        $line(7_000, 'exception', null, 'LogicException', 'Handled: Odd'),
        $line(8_000, 'exception', null, 'RuntimeException', 'Unhandled: No stock'),
        $line(300_000, 'mail', 21, 'App\Mail\Receipt', ''),
    ], 'total' => 10]);
});

it('has the attempts of each queued job, unless its id is unusable', function (): void {
    [$ran, $waiting] = [(string) Str::uuid(), (string) Str::uuid()];
    ($this->store)('queued_job_events', [
        ['at' => 1, 'class' => 'A', 'job_id' => $ran], ['at' => 2, 'class' => 'B', 'job_id' => $waiting], ['at' => 3, 'class' => 'C', 'job_id' => ''],
    ]);
    ($this->store)('job_attempt_events', [['at' => 9, 'class' => 'A', 'job_id' => $ran, 'outcome' => 'failed']], $attempt = (string) Str::uuid7(now()));

    $rows = ($this->list)()['rows'];

    expect(array_column($rows, 'attempts', 'label'))->toBe([
        'A' => ['total' => 1, 'rows' => [
            ['id' => $attempt, 'outcome' => 'failed', 'attempt' => null, 'moment' => (int) now()->addMicroseconds(9)->getPreciseTimestamp(6)],
        ]],
        'B' => ['total' => 0, 'rows' => []],
        'C' => null,
    ])->and($rows[0])->not->toHaveKey('job_id');
});

it('reads no attempts without a queued job', function (): void {
    ($this->store)('query_events', [['at' => 0, 'sql' => 'select 1']]);
    // Whose attempts cannot be read.
    $unreachable = new ClickHouse('127.0.0.1', 1, 'none', 'none', '');
    app()->bind(FindJobAttemptsAction::class, fn (): FindJobAttemptsAction => new FindJobAttemptsAction($unreachable));

    expect(($this->list)()['total'])->toBe(1);

    ($this->store)('queued_job_events', [['at' => 1, 'job_id' => (string) Str::uuid()]]);
    expect(fn (): array => ($this->list)())->toThrow(ClickHouseException::class);
});

it('counts from the first event when nobody knows the start', function (?string $outcome): void {
    if ($outcome !== null) {
        // Stamped with its end.
        ($this->store)('scheduled_task_events', [['at' => 9_000, 'name' => 'a', 'outcome' => $outcome, 'is_timed' => 0]]);
    }

    ($this->store)('query_events', [['at' => 1_000, 'sql' => 'first'], ['at' => 1_001, 'sql' => 'second'], ['at' => 9_500, 'sql' => 'third']]);

    expect(($this->labels)())->toBe([0 => 'first', 1 => 'second', 8_500 => 'third']);
})->with(['no record of the execution itself' => null, 'a task in the background' => 'processed']);

it('puts what is dated before the start at the start', function (): void {
    ($this->request)();
    ($this->store)('query_events', [['at' => -7, 'sql' => 'early']]);

    expect(($this->labels)())->toBe([0 => 'early']);
});

it('looks as far as the execution lasted, and a day beyond', function (): void {
    $day = 86_400 * 1_000_000;
    ($this->request)(2 * $day);
    ($this->store)('query_events', [['at' => (int) (2.9 * $day), 'sql' => 'after the end'], ['at' => (int) (3.1 * $day), 'sql' => 'too late']]);

    expect(array_values(($this->labels)()))->toBe(['after the end']);
});

it('keeps one order among events of the same time', function (): void {
    ($this->store)('query_events', [['at' => 0, 'sql' => 'b'], ['at' => 0, 'sql' => 'a']]);
    ($this->store)('cache_events', [['at' => 0, 'key' => 'z', 'event' => 'miss']]);

    expect(array_column(($this->list)()['rows'], 'label'))->toBe(['z', 'a', 'b']);
});

it('leaves out what another execution did', function (): void {
    ($this->store)('query_events', [['at' => 0, 'sql' => 'own']]);
    ($this->store)('query_events', [['at' => 0, 'sql' => 'foreign']], (string) Str::uuid7(now()));

    expect(array_values(($this->labels)()))->toBe(['own']);
});

it('has the first 500 events, and says how many there are', function (): void {
    ($this->request)();
    ($this->store)('query_events', array_map(fn (int $number): array => ['at' => $number, 'sql' => "select {$number}"], range(1, 300)));
    ($this->store)('cache_events', array_map(fn (int $number): array => ['at' => $number, 'key' => "key:{$number}"], range(301, 501)));

    $list = ($this->list)();

    expect($list['total'])->toBe(501)
        ->and($list['rows'])->toHaveCount(500)
        ->and($list['rows'][499])->toMatchArray(['offset' => 500, 'label' => 'key:500']);
});

it('cuts a long label or detail, and says so', function (): void {
    // "Handled: " counts too.
    $message = fn (int $length): string => str_repeat('ë', $length - strlen('Handled: '));
    ($this->store)('query_events', [['at' => 0, 'sql' => str_repeat('ë', 501)], ['at' => 1, 'sql' => str_repeat('ë', 500)]]);
    ($this->store)('exception_events', [
        ['at' => 2, 'class' => 'A', 'message' => $message(501), 'handled' => 1], ['at' => 3, 'class' => 'A', 'message' => $message(500), 'handled' => 1],
    ]);

    $rows = ($this->list)()['rows'];

    expect(array_column($rows, 'label'))->toBe([str_repeat('ë', 500), str_repeat('ë', 500), 'A', 'A'])
        ->and(array_column($rows, 'is_label_cut'))->toBe([true, false, false, false])
        ->and(array_column($rows, 'detail'))->toBe(['', '', 'Handled: '.$message(500), 'Handled: '.$message(500)])
        ->and(array_column($rows, 'is_detail_cut'))->toBe([false, false, true, false]);
});

it('fails instead of returning nothing when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->list)();
})->throws(ClickHouseException::class);
