<?php

declare(strict_types=1);

use App\Actions\Alerts\FindFailedJobsAction;
use App\Actions\Alerts\FindFailedTasksAction;
use App\Actions\Alerts\FindNewExceptionsAction;
use App\Actions\Alerts\FindServerErrorsAction;
use App\Actions\Environments\FindFirstEventAction;
use App\DTOs\Alerts\CandidateDto;
use App\DTOs\Alerts\KnownSubjectsDto;
use App\Models\AlertFinding;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\EventScope;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->hour = freezeWithinHour();
    $this->environment = Environment::factory()->create();
    $this->scope = EventScope::forEnvironment($this->environment);
    $this->from = $this->hour->subDay()->getTimestamp();
    $this->exceptions = fn (int $threshold = 1, array $known = [], bool $withMessages = false): array => app(FindNewExceptionsAction::class)(
        $this->scope, $threshold, new KnownSubjectsDto($this->from, $known), $withMessages,
    );
    $this->tasks = fn (int $threshold = 1, array $known = []): array => app(FindFailedTasksAction::class)(
        $this->scope, $threshold, new KnownSubjectsDto($this->from, $known),
    );
});

it('finds a new exception by class and file, and not by line', function (): void {
    $fault = ['class' => 'App\Exceptions\OutOfStock', 'file' => 'app/Cart.php', 'user' => '7'];
    storeRecords($this->environment, [
        recordAt($this->hour->subHours(2), 'exception', [...$fault, 'line' => 12, 'message' => 'None of 1207']),
        recordAt($this->hour, 'exception', [...$fault, 'line' => 14, 'message' => 'None of 1208']),
        recordAt($this->hour->addMinute(), 'exception', [...$fault, 'line' => 14, 'message' => 'None of 1209', 'handled' => true]),
        recordAt($this->hour, 'exception', [...$fault, 'file' => 'app/Order.php', 'line' => 12]),
    ]);

    [$order, $cart] = ($this->exceptions)();

    expect($cart)->hour->toEqual($this->hour->subHours(2))
        // Signed-in users are in the summary a second time.
        ->data->toMatchArray(['label' => 'App\Exceptions\OutOfStock', 'place' => 'app/Cart.php:14', 'count' => 3])
        ->data->not->toHaveKey('message')
        ->and($cart->data['group'])->toBe(hash('xxh128', "App\Exceptions\OutOfStock\0app/Cart.php\x0014"))
        ->and($cart->subject)->toBe(md5("App\Exceptions\OutOfStock\0app/Cart.php"))
        ->and($order)->hour->toEqual($this->hour)->data->toMatchArray(['place' => 'app/Order.php:12', 'count' => 1])
        ->and(($this->exceptions)(4))->toBe([])
        ->and(array_column(($this->exceptions)(3), 'subject'))->toBe([$cart->subject])
        ->and(($this->exceptions)(3, withMessages: true)[0]->data['message'])->toBe('None of 1209');
});

it('does not take an exception for new that occurred before the window, nor one it knows', function (): void {
    storeRecords($this->environment, [
        recordAt($this->hour->subDays(3), 'exception', ['class' => 'Old', 'file' => 'a.php', 'line' => 1]),
        recordAt($this->hour, 'exception', ['class' => 'Old', 'file' => 'a.php', 'line' => 2]),
        recordAt($this->hour, 'exception', ['class' => 'Known', 'file' => 'b.php', 'line' => 1]),
        recordAt($this->hour, 'exception', ['class' => 'New', 'file' => 'c.php', 'line' => 1]),
    ]);

    $labels = fn (array $candidates): array => array_map(fn (CandidateDto $candidate): string => $candidate->data['label'], $candidates);

    expect($labels(($this->exceptions)()))->toEqualCanonicalizing(['Known', 'New'])
        ->and($labels(($this->exceptions)(known: [md5("Known\0b.php") => PHP_INT_MAX])))->toBe(['New']);
});

it('finds what arrives hours late, and nothing of an hour to come', function (): void {
    storeRecords($this->environment, [recordAt($this->hour, 'request')]);
    expect(($this->exceptions)())->toBe([])->and(($this->tasks)())->toBe([]);

    $failed = ['outcome' => 'failed', 'name' => 'late'];
    storeRecords($this->environment, [
        recordAt($this->hour->subHours(5), 'exception', ['class' => 'Late']),
        recordAt($this->hour->subHours(5), 'scheduled_task', $failed),
        // Their clock is ahead.
        recordAt($this->hour->addHour(), 'exception', ['class' => 'Early']),
        recordAt($this->hour->addHour(), 'scheduled_task', [...$failed, 'name' => 'early']),
        recordAt($this->hour->addHour(), 'job_attempt', ['outcome' => 'failed']),
    ]);

    expect(($this->exceptions)())->toHaveCount(1)
        ->and(($this->exceptions)()[0])->hour->toEqual($this->hour->subHours(5))->data->label->toBe('Late')
        ->and(($this->tasks)())->toHaveCount(1)
        ->and(($this->tasks)()[0])->hour->toEqual($this->hour->subHours(5))->data->label->toBe('late')
        ->and(app(FindFailedJobsAction::class)($this->scope, 1, $this->from))->toBeNull();
});

it('finds the newest hour with too many failed jobs, without those that are tried again', function (): void {
    $attempt = fn (CarbonImmutable $time, string $class, string $outcome, string $queue = 'default'): string => recordAt(
        $time, 'job_attempt', ['class' => $class, 'outcome' => $outcome, 'queue' => $queue],
    );
    storeRecords($this->environment, [
        ...array_map(fn (): string => $attempt($this->hour->subHours(6), 'App\Jobs\Import', 'failed'), range(1, 3)),
        $attempt($this->hour->subHours(3), 'App\Jobs\Import', 'failed'),
        $attempt($this->hour->subHours(3), 'App\Jobs\Import', 'failed', 'slow'),
        $attempt($this->hour->subHours(3), 'App\Jobs\Export', 'failed'),
        $attempt($this->hour, 'App\Jobs\Import', 'failed'),
        ...array_map(fn (): string => $attempt($this->hour, 'App\Jobs\Import', 'released'), range(1, 5)),
        $attempt($this->hour, 'App\Jobs\Import', 'processed'),
    ]);
    $find = app(FindFailedJobsAction::class);

    expect($find($this->scope, 3, $this->from))->subject->toBe('')->hour->toEqual($this->hour->subHours(3))
        ->data->toBe(['count' => 3, 'top' => [
            ['label' => 'App\Jobs\Import', 'count' => 2], ['label' => 'App\Jobs\Export', 'count' => 1],
        ]])
        ->and($find($this->scope, 1, $this->from)->hour)->toEqual($this->hour)
        ->and($find($this->scope, 1, $this->hour->addHour()->getTimestamp()))->toBeNull()
        ->and($find($this->scope, 4, $this->from))->toBeNull();
});

it('finds each failed task once, also one that ran in the background', function (): void {
    $fail = fn (int $hoursAgo, string $name, array $changes = []): string => recordAt(
        $this->hour->subHours($hoursAgo), 'scheduled_task', ['name' => $name, 'expression' => '0 * * * *', 'outcome' => 'failed', ...$changes],
    );
    $untimed = json_decode($fail(1, 'background'), true);
    unset($untimed['duration']);
    storeRecords($this->environment, [
        $fail(4, 'hourly'), $fail(3, 'hourly'), $fail(3, 'hourly'), json_encode($untimed),
        $fail(0, 'well', ['outcome' => 'processed']), $fail(0, 'skipped', ['outcome' => 'skipped']),
    ]);

    [$background, $hourly] = ($this->tasks)();

    expect(($this->tasks)())->toHaveCount(2)
        ->and($background)->hour->toEqual($this->hour->subHour())->data->toMatchArray(['label' => 'background', 'count' => 1])
        ->and($hourly)->hour->toEqual($this->hour->subHours(3))->data->toMatchArray(['label' => 'hourly', 'place' => '0 * * * *', 'count' => 2])
        ->and($hourly->subject)->toBe($hourly->data['group'])
        ->and(array_column(($this->tasks)(2), 'subject'))->toBe([$hourly->subject])
        // Known up to an hour, it counts again from then on.
        ->and(($this->tasks)(2, [$hourly->subject => $this->hour->subHours(2)->getTimestamp()]))->toBe([])
        ->and(($this->tasks)(2, [$hourly->subject => $this->hour->subHours(3)->getTimestamp()]))->toHaveCount(1);
});

it('finds the tenth task beside nine that are known and fail every hour', function (): void {
    $records = [];

    foreach (range(1, 10) as $number) {
        foreach (range($number === 10 ? 20 : 0, 20) as $hoursAgo) {
            $records[] = recordAt($this->hour->subHours($hoursAgo), 'scheduled_task', ['name' => "task {$number}", 'outcome' => 'failed']);
        }
    }

    storeRecords($this->environment, $records);
    $known = [];

    foreach (($this->tasks)() as $candidate) {
        if ($candidate->data['label'] !== 'task 10') {
            $known[$candidate->subject] = $this->hour->addHours(7)->getTimestamp();
        }
    }

    expect($known)->toHaveCount(9)
        ->and(($this->tasks)(known: $known))->toHaveCount(1)
        ->and(($this->tasks)(known: $known)[0]->data['label'])->toBe('task 10');
});

it('counts the errors of the server by hour, and no hour with too few requests', function (): void {
    $requests = fn (int $hoursAgo, int $number, int $status): array => array_map(
        fn (): string => recordAt($this->hour->subHours($hoursAgo), 'request', ['status' => $status, 'user' => '7']), range(1, $number),
    );
    storeRecords($this->environment, [
        ...$requests(0, 90, 200), ...$requests(0, 10, 503),
        ...$requests(1, 98, 200), ...$requests(1, 1, 500),
        ...$requests(2, 100, 404),
        ...$requests(-1, 100, 500),
    ]);

    expect(app(FindServerErrorsAction::class)($this->scope, $this->from))->toBe([
        ['hour' => $this->hour->getTimestamp(), 'errors' => 10, 'requests' => 100],
        ['hour' => $this->hour->subHours(2)->getTimestamp(), 'errors' => 0, 'requests' => 100],
    ]);
});

it('finds when events first arrived', function (): void {
    $find = app(FindFirstEventAction::class);
    expect($find($this->scope))->toBeNull();

    storeReceipts($this->environment, [[$this->hour->subDays(5), 0], [$this->hour->subDays(4), 3], [$this->hour, 2]]);

    expect($find($this->scope))->toEqual($this->hour->subDays(4));
});

it('sees nothing of another environment that has the same', function (): void {
    $records = [
        recordAt($this->hour, 'exception', ['class' => 'Same']),
        recordAt($this->hour, 'scheduled_task', ['name' => 'same', 'outcome' => 'failed']),
        recordAt($this->hour, 'job_attempt', ['class' => 'Same', 'outcome' => 'failed']),
        ...array_map(fn (): string => recordAt($this->hour, 'request', ['status' => 500]), range(1, 100)),
    ];
    $read = fn (): array => [
        ($this->exceptions)(withMessages: true), ($this->tasks)(), app(FindFailedJobsAction::class)($this->scope, 1, $this->from),
        app(FindServerErrorsAction::class)($this->scope, $this->from), app(FindFirstEventAction::class)($this->scope),
    ];
    storeRecords(Environment::factory()->create(), [...$records, recordAt($this->hour->subDays(3), 'exception', ['class' => 'Same'])]);
    expect($read())->toEqual([[], [], null, [], null]);

    storeRecords($this->environment, $records);
    $alone = $read();
    expect($alone[0])->toHaveCount(1)->and($alone[0][0]->data['count'])->toBe(1)
        ->and($alone[1][0]->data['count'])->toBe(1)
        ->and($alone[2]->data['count'])->toBe(1)
        ->and($alone[3][0]['requests'])->toBe(100);

    storeRecords(Environment::factory()->create(), [...$records, ...$records]);
    expect($read())->toEqual($alone);
});

it('makes one candidate of more than twenty groups', function (int $number): void {
    storeRecords($this->environment, array_merge(...array_map(fn (int $one): array => [
        ...array_fill(0, $one <= 6 ? 8 - $one : 1, recordAt($this->hour, 'exception', ['class' => "Fault {$one}", 'file' => 'a.php', 'line' => $one])),
        recordAt($this->hour, 'scheduled_task', ['name' => "task {$one}", 'outcome' => 'failed']),
    ], range(1, $number))));

    if ($number === 20) {
        expect(($this->exceptions)())->toHaveCount(20)->and(($this->tasks)())->toHaveCount(20);

        return;
    }

    [$exceptions] = ($this->exceptions)(withMessages: true);

    expect(($this->exceptions)())->toHaveCount(1)
        ->and($exceptions)->subject->toBe(AlertFinding::TOO_MANY)->hour->toEqual($this->hour)
        ->data->toBe(['number' => $number, 'top' => array_map(
            fn (int $one): array => ['label' => "Fault {$one}", 'place' => "a.php:{$one}", 'count' => 8 - $one], range(1, 5),
        )])
        ->and(($this->tasks)())->toHaveCount(1)
        ->and(($this->tasks)()[0])->subject->toBe(AlertFinding::TOO_MANY)->data->number->toBe($number)->data->top->toHaveCount(5);
})->with([20, 21, 205]);

it('says how many are left when not every known one can be named', function (): void {
    storeRecords($this->environment, array_map(
        fn (string $class): string => recordAt($this->hour, 'exception', ['class' => $class, 'file' => 'a.php']), ['Known', 'New'],
    ));
    $others = array_fill_keys(array_map(fn (int $one): string => md5((string) $one), range(1, 1_000)), PHP_INT_MAX);
    $known = [...$others, md5("Known\0a.php") => PHP_INT_MAX];

    [$left] = ($this->exceptions)(known: $known);

    expect($left)->subject->toBe(AlertFinding::TOO_MANY)->data->number->toBe(1)->data->top->toHaveCount(1)
        ->and(($this->exceptions)(known: [...$known, md5("New\0a.php") => PHP_INT_MAX]))->toBe([]);
});

it('can store and read back what is no text to PostgreSQL', function (string $text, string $stored): void {
    storeRecords($this->environment, [
        recordAt($this->hour, 'exception', ['class' => $text, 'message' => $text, 'file' => $text]),
        recordAt($this->hour, 'scheduled_task', ['name' => $text, 'outcome' => 'failed']),
    ]);

    [$exception] = ($this->exceptions)(withMessages: true);
    [$task] = ($this->tasks)();
    $finding = AlertFinding::factory()->create(['data' => [$exception->data, $task->data]]);

    expect($finding->fresh()->data[0]['message'])->toBe($stored)
        ->and($finding->fresh()->data[0]['label'])->toBe($stored)
        ->and($finding->fresh()->data[0]['place'])->toStartWith(mb_substr($stored, 0, 490))
        ->and($finding->fresh()->data[1]['label'])->toBe($stored);
})->with([
    'NUL' => ["class@anonymous\0/app/a.php", 'class@anonymous␀/app/a.php'],
    'a long character at the cut' => [str_repeat('é', 499).'🚀🚀', str_repeat('é', 499).'🚀'],
]);

it('makes text of bytes that are none', function (): void {
    $candidate = CandidateDto::of('', 0, ['label' => "caf\xE9", 'top' => [['label' => str_repeat('a', 498)."\xF0\x9F\x9A\x80\xF0\x9F"]]]);

    AlertFinding::factory()->create(['data' => $candidate->data]);

    expect(AlertFinding::sole()->data)->toBe(['top' => [['label' => str_repeat('a', 498).'🚀?']], 'label' => 'caf?']);
});

it('never takes an unreachable ClickHouse for nothing found', function (Closure $read): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    expect(fn () => $read($this->scope, $this->from))->toThrow(ClickHouseException::class);
})->with([
    'exceptions' => [fn (EventScope $scope, int $from) => app(FindNewExceptionsAction::class)($scope, 1, new KnownSubjectsDto($from))],
    'jobs' => [fn (EventScope $scope, int $from) => app(FindFailedJobsAction::class)($scope, 1, $from)],
    'tasks' => [fn (EventScope $scope, int $from) => app(FindFailedTasksAction::class)($scope, 1, new KnownSubjectsDto($from))],
    'requests' => [fn (EventScope $scope, int $from) => app(FindServerErrorsAction::class)($scope, $from)],
    'first event' => [fn (EventScope $scope, int $from) => app(FindFirstEventAction::class)($scope)],
]);
