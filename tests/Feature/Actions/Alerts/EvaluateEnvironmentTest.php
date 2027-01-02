<?php

declare(strict_types=1);

use App\Actions\Alerts\ComposeMessageAction;
use App\Actions\Alerts\EvaluateEnvironmentAction;
use App\Enums\AlertTrigger;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use App\Models\AlertRule;
use App\Models\AlertSetting;
use App\Models\Environment;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    // Long enough ago to go on by days. ClickHouse keeps what is recent by its own clock.
    $this->hour = freezeWithinHour(hoursAgo: 15 * 24);
    $this->environment = Environment::factory()->create();

    // As of an environment that has been watched for a while.
    $this->watch = fn (?CarbonImmutable $since = null, ?CarbonImmutable $newSince = null) => AlertSetting::factory()->create([
        'environment_id' => $this->environment->id,
        'created_at' => $since ?? $this->hour->subDays(20),
        'new_since' => $newSince ?? $since ?? $this->hour->subDays(20),
    ]);
    $this->look = fn (): bool => app(EvaluateEnvironmentAction::class)(Environment::findOrFail($this->environment->id));
    // Two rounds, a minute apart.
    $this->lookTwice = function (): void {
        foreach (range(1, 2) as $round) {
            expect(($this->look)())->toBeTrue();
            $this->travel(1)->minutes();
        }
    };
    // The same with somebody who is told, after each round as the notifier does it.
    $this->lookTwiceAndTell = function (): void {
        foreach (range(1, 2) as $round) {
            expect(($this->look)())->toBeTrue();
            app(ComposeMessageAction::class)($this->environment->id);
            $this->travel(1)->minutes();
        }
    };
    $this->askForAlerts = function (): void {
        mailOn();
        $user = User::factory()->create();
        $this->environment->team->users()->attach($user, ['role' => 'member']);
        subscribe($user, $this->environment);
    };
    $this->rule = fn (AlertTrigger $trigger, array $changes = []) => AlertRule::factory()->create([
        'environment_id' => $this->environment->id, 'trigger' => $trigger, 'threshold' => $trigger->defaultThreshold(),
        'watched_since' => $this->hour->subDays(20), ...$changes,
    ]);
    $this->findings = fn (AlertTrigger $trigger) => AlertFinding::query()->where('trigger', $trigger)->orderBy('id')->get();
    $this->confirmed = fn (AlertTrigger $trigger) => ($this->findings)($trigger)->whereNotNull('confirmed_at')->values();
    $this->store = fn (array $records) => storeRecords($this->environment, $records);
    $this->exception = fn (CarbonImmutable $time, string $class, array $changes = []): string => recordAt(
        $time, 'exception', ['class' => $class, 'file' => 'app/A.php', 'line' => 1, ...$changes],
    );
    $this->requests = fn (CarbonImmutable $time, int $errors, int $number = 100): array => array_map(
        fn (int $one): string => recordAt($time, 'request', ['status' => $one <= $errors ? 500 : 200]), range(1, $number),
    );
    $this->useClickHousePort = function (int $port): void {
        config(['laradar.clickhouse.port' => $port]);
        app()->forgetInstance(ClickHouse::class);
    };
});

describe('twice', function (): void {
    it('suspects in one round and confirms in the next', function (): void {
        ($this->watch)();
        ($this->store)([($this->exception)($this->hour, 'Fault', ['message' => 'of 1207'])]);

        ($this->look)();
        expect(($this->findings)(AlertTrigger::NewException))->toHaveCount(1)
            ->and(($this->confirmed)(AlertTrigger::NewException))->toHaveCount(0);

        ($this->store)([($this->exception)($this->hour->addMinutes(5), 'Fault')]);
        $this->travel(1)->minutes();
        ($this->look)();

        [$finding] = ($this->confirmed)(AlertTrigger::NewException);
        // The figures are those of the second look.
        expect($finding)->hour->toEqual($this->hour)->confirmed_at->toEqual(now())->settled_at->toBeNull()
            ->and($finding->data)->toMatchArray(['label' => 'Fault', 'count' => 2])->not->toHaveKey('message')
            ->and(AlertSetting::sole()->evaluated_at)->toEqual(now());

        $this->travel(1)->minutes();
        ($this->lookTwice)();
        expect(AlertFinding::count())->toBe(1);
    });

    it('drops what the second look does not find', function (): void {
        ($this->watch)();
        ($this->store)([($this->exception)($this->hour, 'Fault')]);
        ($this->look)();
        expect(AlertFinding::count())->toBe(1);

        // It had occurred before, in an hour that was being repaired.
        ($this->store)([($this->exception)($this->hour->subDays(9), 'Fault')]);
        ($this->look)();

        expect(AlertFinding::count())->toBe(0);
    });

    it('changes nothing in a round in which ClickHouse fails', function (): void {
        ($this->watch)();
        AlertFinding::factory()->create(['environment_id' => $this->environment->id, 'trigger' => AlertTrigger::ServerErrors, 'subject' => '', 'hour' => $this->hour]);
        ($this->store)([($this->exception)($this->hour, 'Fault')]);
        ($this->look)();
        $before = AlertFinding::query()->orderBy('id')->get()->toArray();
        $logged = [];
        Log::listen(function ($message) use (&$logged): void {
            $logged[] = [$message->message, $message->context];
        });

        $port = config('laradar.clickhouse.port');
        ($this->useClickHousePort)(1);
        $this->travel(1)->minutes();

        expect(($this->look)())->toBeFalse()
            ->and(AlertFinding::query()->orderBy('id')->get()->toArray())->toBe($before)
            // Its turn is over, or it would always be the first.
            ->and(AlertSetting::sole()->evaluated_at)->toEqual(now())
            ->and($logged)->toHaveCount(1)
            ->and(array_keys($logged[0][1]))->toBe(['environment', 'code', 'error']);

        ($this->useClickHousePort)($port);
        ($this->look)();
        expect(($this->confirmed)(AlertTrigger::NewException))->toHaveCount(1);
    });
});

describe('known', function (): void {
    it('finds failures again only after six hours', function (): void {
        ($this->watch)();
        $fail = fn (CarbonImmutable $time): array => [
            ...array_map(fn (): string => recordAt($time, 'job_attempt', ['outcome' => 'failed', 'class' => 'Import']), range(1, 10)),
            recordAt($time, 'scheduled_task', ['name' => 'prune', 'outcome' => 'failed']),
        ];
        ($this->store)($fail($this->hour));
        ($this->lookTwice)();
        expect(($this->confirmed)(AlertTrigger::FailedJobs))->toHaveCount(1)
            ->and(($this->confirmed)(AlertTrigger::FailedJobs)[0]->data)->toBe(['top' => [['count' => 10, 'label' => 'Import']], 'count' => 10])
            ->and(($this->confirmed)(AlertTrigger::FailedTask))->toHaveCount(1);

        // The last hour within it, and then the first one after it.
        foreach ([[6, 1], [7, 2]] as [$hours, $number]) {
            $this->travelTo($this->hour->addHours($hours)->addMinutes(30));
            ($this->store)($fail($this->hour->addHours($hours)));
            ($this->lookTwice)();

            expect(($this->confirmed)(AlertTrigger::FailedJobs))->toHaveCount($number)
                ->and(($this->confirmed)(AlertTrigger::FailedTask))->toHaveCount($number);
        }
    });

    it('makes one finding of each problem of a day without the notifier, and one message of all', function (): void {
        ($this->watch)();
        ($this->askForAlerts)();
        $fail = fn (CarbonImmutable $time): array => [
            ...array_map(fn (): string => recordAt($time, 'job_attempt', ['outcome' => 'failed']), range(1, 10)),
            recordAt($time, 'scheduled_task', ['name' => 'prune', 'outcome' => 'failed']),
        ];
        $records = [];

        foreach (range(0, 23) as $hoursAgo) {
            $records = [...$records, ...$fail($this->hour->subHours($hoursAgo))];
        }

        ($this->store)($records);
        ($this->lookTwiceAndTell)();

        foreach (range(0, 6) as $hours) {
            $this->travelTo($this->hour->addHours($hours)->addMinutes(40));
            $hours === 0 || ($this->store)($fail($this->hour->addHours($hours)));
            ($this->lookTwiceAndTell)();
        }

        expect(($this->findings)(AlertTrigger::FailedJobs))->toHaveCount(1)
            ->and(($this->findings)(AlertTrigger::FailedJobs)[0]->hour)->toEqual($this->hour)
            ->and(($this->findings)(AlertTrigger::FailedTask))->toHaveCount(1)
            ->and(AlertMessage::count())->toBe(1);
    });

    it('does not report what happened before a rule was switched on or changed', function (array $rule): void {
        ($this->watch)();
        ($this->rule)(AlertTrigger::FailedTask, array_map(fn (Closure $time): CarbonImmutable => $time(), $rule));
        ($this->store)([
            recordAt($this->hour->subDay(), 'scheduled_task', ['name' => 'yesterday', 'outcome' => 'failed']),
            recordAt($this->hour, 'scheduled_task', ['name' => 'this hour', 'outcome' => 'failed']),
        ]);
        ($this->lookTwice)();
        expect(AlertFinding::count())->toBe(0);

        $this->travelTo($this->hour->addHour()->addMinutes(5));
        ($this->store)([recordAt($this->hour->addHour(), 'scheduled_task', ['name' => 'next hour', 'outcome' => 'failed'])]);
        ($this->lookTwice)();
        expect(AlertFinding::sole()->data['label'])->toBe('next hour');
    })->with([
        'on' => [['watched_since' => fn () => CarbonImmutable::now()]],
        'changed' => [['changed_at' => fn () => CarbonImmutable::now()]],
    ]);

    it('asks nothing for a rule that is off, and ends what it found', function (): void {
        ($this->watch)();

        foreach (AlertTrigger::ofEnvironments() as $trigger) {
            ($this->rule)($trigger, ['is_on' => false]);
        }

        $open = AlertFinding::factory()->create([
            'environment_id' => $this->environment->id, 'trigger' => AlertTrigger::NoEvents, 'subject' => '', 'data' => ['last_event_at' => now()->toJSON()],
        ]);
        AlertFinding::factory()->suspected()->create(['environment_id' => $this->environment->id, 'trigger' => AlertTrigger::FailedTask]);
        ($this->useClickHousePort)(1);

        expect(($this->look)())->toBeTrue()
            ->and(AlertFinding::sole()->id)->toBe($open->id)
            ->and(AlertFinding::sole()->ended_at)->toEqual(now());
    });

    it('sees one new exception beside 250 that were found one by one', function (): void {
        ($this->watch)();
        $records = [];

        foreach (range(1, 250) as $number) {
            $time = $this->hour->subHours($number % 160);
            $records[] = ($this->exception)($time, "Known {$number}");
            $records[] = ($this->exception)($this->hour, "Known {$number}");
            AlertFinding::factory()->create([
                'environment_id' => $this->environment->id, 'subject' => md5("Known {$number}\0app/A.php"), 'hour' => $time,
            ]);
        }

        ($this->store)([...$records, ($this->exception)($this->hour->subHours(100), 'New')]);
        ($this->lookTwice)();

        expect(AlertFinding::count())->toBe(251)
            ->and(AlertFinding::query()->latest('id')->first()->data['label'])->toBe('New');
    });

    it('says only how many are new when more are known than can be named', function (): void {
        ($this->watch)();
        $classes = array_map(fn (int $number): string => "Known {$number}", range(1, 1_001));
        AlertFinding::query()->insert(array_map(fn (string $class): array => AlertFinding::factory()->raw([
            'environment_id' => $this->environment->id, 'trigger' => 'new_exception', 'subject' => md5("{$class}\0app/A.php"),
            'hour' => $this->hour, 'covers_until' => $this->hour, 'data' => '{}',
        ]), $classes));
        ($this->store)(array_map(fn (string $class): string => ($this->exception)($this->hour, $class), $classes));

        ($this->lookTwice)();
        expect(AlertFinding::count())->toBe(1_001);

        ($this->store)([($this->exception)($this->hour, 'New')]);
        ($this->lookTwice)();
        ($this->lookTwice)();

        expect(AlertFinding::count())->toBe(1_002)
            ->and(AlertFinding::query()->latest('id')->first())->subject->toBe(AlertFinding::TOO_MANY)->data->number->toBe(1);
    });
});

describe('flood', function (): void {
    it('lists twenty new exceptions, and counts more', function (int $number, int $rows): void {
        ($this->watch)();
        ($this->store)(array_map(fn (int $one): string => ($this->exception)($this->hour, "Fault {$one}"), range(1, $number)));
        ($this->lookTwice)();

        expect(($this->confirmed)(AlertTrigger::NewException))->toHaveCount($rows);
    })->with([[20, 20], [21, 1]]);

    it('takes one that goes on for hours for the same', function (): void {
        ($this->watch)();
        ($this->askForAlerts)();
        $flood = fn (int $hour): array => array_map(
            fn (int $one): string => ($this->exception)($this->hour->addHours($hour), "Fault {$hour}-{$one}"), range(1, 25),
        );
        // Suspected at the end of one hour, and confirmed in the next, in which others are new.
        $this->travelTo($this->hour->addMinutes(59)->addSeconds(30));
        ($this->store)($flood(0));
        ($this->look)();
        $this->travel(1)->minutes();
        ($this->store)($flood(1));
        ($this->lookTwiceAndTell)();

        expect(AlertFinding::sole())->data->number->toBe(50)->covers_until->toEqual($this->hour->addHour())->and(AlertMessage::count())->toBe(1);

        foreach ([2, 3] as $hour) {
            $this->travelTo($this->hour->addHours($hour)->addMinutes(10));
            ($this->store)($flood($hour));
            ($this->lookTwiceAndTell)();
            expect(AlertFinding::sole())->covers_until->toEqual($this->hour->addHours($hour))->data->number->toBe(50)
                ->and(AlertMessage::count())->toBe(1);
        }

        // A day later it is told anew.
        $this->travelTo($this->hour->addHours(26)->addMinutes(10));
        ($this->store)($flood(26));
        ($this->lookTwiceAndTell)();
        expect(($this->confirmed)(AlertTrigger::NewException))->toHaveCount(2)->and(AlertMessage::count())->toBe(2);
    });

    it('takes the place of single ones that were only suspected', function (): void {
        ($this->watch)();
        ($this->store)([($this->exception)($this->hour, 'First')]);
        ($this->look)();
        ($this->store)(array_map(fn (int $one): string => ($this->exception)($this->hour, "Fault {$one}"), range(1, 20)));
        ($this->lookTwice)();

        expect(AlertFinding::sole())->subject->toBe(AlertFinding::TOO_MANY)->confirmed_at->not->toBeNull()->data->number->toBe(21);
    });

    it('sees one new exception five hours after ten thousand', function (): void {
        ($this->watch)();
        ($this->store)(array_map(fn (int $one): string => ($this->exception)($this->hour, "Fault {$one}"), range(1, 10_000)));
        ($this->lookTwice)();
        expect(AlertFinding::sole()->data['number'])->toBe(10_000);

        $this->travelTo($this->hour->addHours(5)->addMinutes(10));
        ($this->store)([($this->exception)($this->hour->addHours(5), 'New'), ($this->exception)($this->hour->addHours(5), 'Fault 7')]);
        ($this->lookTwice)();

        expect(AlertFinding::count())->toBe(2)
            ->and(AlertFinding::query()->latest('id')->first()->data['label'])->toBe('New');
    });

    it('is quiet about all tasks for six hours after many failed', function (): void {
        ($this->watch)();
        $fail = fn (int $hour, int $number): array => array_map(
            fn (int $one): string => recordAt($this->hour->addHours($hour), 'scheduled_task', ['name' => "task {$one}", 'outcome' => 'failed']), range(1, $number),
        );
        ($this->store)($fail(0, 30));
        ($this->lookTwice)();
        $this->travelTo($this->hour->addHours(6)->addMinutes(10));
        ($this->store)($fail(6, 30));
        ($this->lookTwice)();
        expect(AlertFinding::sole()->data['number'])->toBe(30);

        $this->travelTo($this->hour->addHours(7)->addMinutes(10));
        ($this->store)($fail(7, 2));
        ($this->lookTwice)();
        expect(($this->confirmed)(AlertTrigger::FailedTask))->toHaveCount(3);
    });
});

describe('learning', function (): void {
    it('takes every exception of the first day of an environment for known', function (): void {
        ($this->look)();
        expect(AlertSetting::sole()->new_since)->toBeNull();

        // The receipt of the drainer has the time of the real clock.
        storeReceipts($this->environment, [[CarbonImmutable::now(), 1]]);
        ($this->store)([($this->exception)($this->hour, 'Of the first day')]);
        ($this->lookTwice)();
        // A day after the first events, and then the next full hour.
        expect(AlertSetting::sole()->new_since)->toEqual($this->hour->addHours(25))->and(AlertFinding::count())->toBe(0);

        $this->travelTo($this->hour->addHours(25)->addMinutes(20));
        ($this->store)([
            ($this->exception)($this->hour->addHours(24), 'Before the hour'),
            ($this->exception)($this->hour->addHours(25), 'Of the first day'),
            ($this->exception)($this->hour->addHours(25), 'New'),
        ]);
        ($this->lookTwice)();
        expect(AlertFinding::sole()->data['label'])->toBe('New');
    });

    it('begins with the next hour where events have arrived for long', function (): void {
        storeReceipts($this->environment, [[$this->hour->subDays(4), 1]]);
        ($this->store)([($this->exception)($this->hour, 'Before the upgrade')]);
        ($this->lookTwice)();

        expect(AlertSetting::sole()->new_since)->toEqual($this->hour->addHour())
            ->and(($this->findings)(AlertTrigger::NewException))->toHaveCount(0);
    });

    it('sees what occurs every day even if events are kept for one day', function (): void {
        ($this->watch)();
        ($this->store)([
            ($this->exception)($this->hour->startOfDay()->subHours(3), 'Of both days'), ($this->exception)($this->hour->startOfDay(), 'Of both days'),
            ($this->exception)($this->hour->startOfDay(), 'Of today'),
        ]);
        config(['laradar.retention_days' => 1]);
        ($this->lookTwice)();

        expect(AlertFinding::sole()->data['label'])->toBe('Of today');
    });

    it('keeps the message of an exception only where that is allowed', function (): void {
        ($this->watch)()->update(['includes_messages' => true]);
        ($this->store)([($this->exception)($this->hour, 'Fault', ['message' => 'None of 1207'])]);
        ($this->lookTwice)();

        expect(AlertFinding::sole()->data['message'])->toBe('None of 1207');
    });
});

describe('errors of the server', function (): void {
    it('finds a share of them, and its end', function (): void {
        ($this->watch)();
        ($this->store)(($this->requests)($this->hour, 4));
        ($this->lookTwice)();
        expect(AlertFinding::count())->toBe(0);

        ($this->store)(($this->requests)($this->hour, 7));
        ($this->lookTwice)();
        [$finding] = ($this->confirmed)(AlertTrigger::ServerErrors);
        expect($finding->data)->toEqual(['count' => 11, 'requests' => 200, 'share' => 5.5]);

        // Too few requests to judge, then enough: the first says nothing.
        $this->travelTo($this->hour->addHour()->addMinutes(10));
        ($this->store)(($this->requests)($this->hour->addHour(), 0, 99));
        ($this->lookTwice)();
        expect($finding->fresh()->ended_at)->toBeNull();
        ($this->store)(($this->requests)($this->hour->addHour(), 0, 1));
        ($this->lookTwice)();
        expect($finding->fresh()->ended_at)->not->toBeNull();

        // An hour of its own after the end, and an hour of time.
        $this->travelTo($this->hour->addHours(2)->addMinutes(5));
        ($this->store)(($this->requests)($this->hour->addHours(2), 50));
        ($this->lookTwice)();
        expect(AlertFinding::count())->toBe(1);
        $this->travelTo($this->hour->addHours(2)->addMinutes(15));
        ($this->lookTwice)();
        expect(($this->confirmed)(AlertTrigger::ServerErrors))->toHaveCount(2);
    });

    it('stays one finding while it lasts, and ends after a day that cannot be judged', function (): void {
        ($this->watch)();

        foreach (range(0, 3) as $hour) {
            $this->travelTo($this->hour->addHours($hour)->addMinutes(30));
            ($this->store)(($this->requests)($this->hour->addHours($hour), 10));
            ($this->lookTwice)();
        }

        expect(($this->findings)(AlertTrigger::ServerErrors))->toHaveCount(1)->and(AlertFinding::sole()->ended_at)->toBeNull();

        $this->travelTo($this->hour->addHours(27)->addMinutes(30));
        ($this->look)();
        expect(AlertFinding::query()->where('trigger', AlertTrigger::ServerErrors)->sole()->ended_at)->toBeNull();
        $this->travelTo($this->hour->addHours(28)->addMinutes(30));
        ($this->look)();
        expect(AlertFinding::query()->where('trigger', AlertTrigger::ServerErrors)->sole()->ended_at)->not->toBeNull();
    });
});

describe('silence', function (): void {
    beforeEach(function (): void {
        // The last events arrived at half past, so 24 hours are over at half past.
        $this->silentSince = function (CarbonImmutable $time): void {
            storeReceipts($this->environment, [[$time, 3], [$time->addHours(2), 0]]);
        };
        $this->silence = fn () => ($this->confirmed)(AlertTrigger::NoEvents);
    });

    it('finds one after a day, at the hour in which it became one, and its end', function (): void {
        ($this->watch)();
        ($this->silentSince)($this->hour->subDay()->addMinutes(31));
        ($this->look)();
        expect(AlertFinding::count())->toBe(0);

        $this->travel(5)->minutes();
        ($this->lookTwice)();
        [$silence] = ($this->silence)();
        expect($silence)->hour->toEqual($this->hour)->ended_at->toBeNull()
            ->and($silence->data)->toEqual(['hours' => 24, 'last_event_at' => $this->hour->subDay()->addMinutes(31)->toJSON()]);

        $this->travel(5)->days();
        ($this->lookTwice)();
        expect(($this->silence)())->toHaveCount(1);

        storeReceipts($this->environment, [[CarbonImmutable::now(), 1]]);
        ($this->lookTwice)();
        expect($silence->fresh()->ended_at)->not->toBeNull();

        $this->travel(25)->hours();
        ($this->lookTwice)();
        expect(($this->silence)())->toHaveCount(2);
    });

    it('reports nothing of an environment that never sent anything', function (): void {
        ($this->watch)();
        ($this->lookTwice)();
        expect(AlertFinding::count())->toBe(0);
    });

    it('does not take a fault of this install for a silence', function (): void {
        ($this->watch)();
        ($this->silentSince)($this->hour->subDays(2));
        DB::table('alert_notifier')->update(['behind_at' => now()->subMinutes(50)]);
        ($this->lookTwice)();
        expect(AlertFinding::count())->toBe(0);

        $this->travel(10)->minutes();
        ($this->lookTwice)();
        expect(($this->silence)())->toHaveCount(1);
    });

    it('is not one if it began before anybody watched', function (int $minutes, int $number): void {
        // Crossed at half past.
        ($this->silentSince)($this->hour->subDay()->addMinutes(30));
        ($this->watch)();
        ($this->rule)(AlertTrigger::NoEvents, ['watched_since' => $this->hour->addMinutes(30 + $minutes)]);
        $this->travelTo($this->hour->addMinutes(50));
        ($this->lookTwice)();

        expect(($this->silence)())->toHaveCount($number);
    })->with(['switched on ten minutes after' => [10, 0], 'ten minutes before' => [-10, 1]]);

    it('is not one if the environment was silent at the upgrade', function (): void {
        ($this->silentSince)($this->hour->subDays(3));
        ($this->lookTwice)();
        $this->travel(2)->days();
        ($this->lookTwice)();

        expect(AlertFinding::count())->toBe(0);
    });

    it('stays the same whatever happens to the threshold', function (): void {
        ($this->watch)();
        ($this->silentSince)($this->hour->subHours(30));
        ($this->lookTwice)();
        $rule = ($this->rule)(AlertTrigger::NoEvents);

        foreach ([48, 24] as $threshold) {
            AlertRule::query()->where('trigger', AlertTrigger::NoEvents)->update(['threshold' => $threshold, 'changed_at' => now()]);
            ($this->lookTwice)();
            expect(AlertFinding::sole())->ended_at->toBeNull()->hour->toEqual($this->hour->subHours(6));
        }
    });

    it('is found when a lowered threshold makes it one', function (): void {
        ($this->watch)();
        ($this->silentSince)($this->hour->subHours(30));
        ($this->rule)(AlertTrigger::NoEvents, ['threshold' => 48]);
        ($this->lookTwice)();
        expect(AlertFinding::count())->toBe(0);

        AlertRule::query()->where('trigger', AlertTrigger::NoEvents)->update(['threshold' => 24, 'changed_at' => now()]);
        ($this->lookTwice)();
        expect(($this->silence)())->toHaveCount(1)->and(($this->silence)()[0]->hour)->toEqual($this->hour);
    });
});

it('throws nothing and keeps nothing when the environment is deleted meanwhile', function (): void {
    atTheSameMoment(function (): array {
        $environment = Environment::factory()->create();
        AlertSetting::factory()->create(['environment_id' => $environment->id, 'created_at' => now()->subDays(20), 'new_since' => now()->subDays(20)]);
        storeRecords($environment, [eventRecord('exception')]);

        return [$environment, [
            function () use ($environment): void {
                // Read before the lock, as by the notifier.
                app()->forgetInstance(ClickHouse::class);
                app(EvaluateEnvironmentAction::class)((new Environment)->forceFill(['id' => $environment->id, 'uuid' => $environment->uuid]));
            },
            fn () => Environment::findOrFail($environment->id)->delete(),
        ]];
    }, function (array $results): void {
        expect($results)->toBe(['done', 'done'])
            ->and(Environment::count())->toBe(0)
            ->and(AlertFinding::count())->toBe(0);
    });
});

it('judges by the environment alone', function (): void {
    ($this->watch)();
    storeRecords(Environment::factory()->create(), [eventRecord('exception'), recordAt($this->hour, 'scheduled_task', ['outcome' => 'failed'])]);
    ($this->lookTwice)();

    expect(AlertFinding::count())->toBe(0)
        ->and(EventScope::forEnvironment($this->environment)->environmentUuid)->toBe($this->environment->uuid);
});
