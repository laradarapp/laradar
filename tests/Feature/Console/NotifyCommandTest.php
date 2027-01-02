<?php

declare(strict_types=1);

use App\Actions\Alerts\PruneAlertsAction;
use App\Enums\AlertTrigger;
use App\Mail\BrandedMail;
use App\Models\AlertDelivery;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use App\Models\AlertSetting;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    $this->hour = freezeWithinHour();
    mailOn();
    Sleep::fake(syncWithCarbon: true);
    File::ensureDirectoryExists($this->spoolPath());
    $this->logged = [];
    Log::listen(function (MessageLogged $message): void {
        $this->logged[] = [$message->message, $message->context];
    });

    $this->user = User::factory()->create(['email' => 'sam@acme.example']);
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->watch = fn (Environment $environment) => AlertSetting::factory()->create([
        'environment_id' => $environment->id, 'created_at' => now()->subDays(20), 'new_since' => now()->subDays(20),
    ]);
    ($this->watch)($this->environment);
    subscribe($this->user, $this->environment);

    $this->notifier = fn (): object => DB::table('alert_notifier')->sole();
    $this->throws = fn (Environment $environment) => storeRecords(
        $environment, [recordAt($this->hour, 'exception', ['class' => 'FaultOfCustomer7', 'file' => 'a.php', 'line' => 1])],
    );
});

it('suspects in one round, and tells in the next', function (): void {
    ($this->throws)($this->environment);

    $this->artisan('laradar:notify --once')->assertSuccessful();
    Mail::assertNothingSent();
    expect(($this->notifier)())->ran_at->toBe(now()->toDateTimeString())->completed_at->toBe(now()->toDateTimeString());

    foreach ([1, 2] as $time) {
        $this->travel(1)->minutes();
        $this->artisan('laradar:notify --once')->assertSuccessful();
        Mail::assertSentCount(1);
    }

    Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail): bool => $mail->hasTo('sam@acme.example')
        && $mail->entries[0]['label'] === 'FaultOfCustomer7' && ! str_contains($mail->title, 'Fault'));
    expect($this->logged)->toBe([]);
});

it('looks every minute, and ends after an hour', function (): void {
    ($this->throws)($this->environment);
    $startedAt = now()->toImmutable();
    $rounds = [];
    DB::listen(function ($query) use (&$rounds): void {
        if (str_contains($query->sql, 'pg_try_advisory_lock')) {
            $rounds[] = now()->getTimestamp();
        }
    });

    $this->artisan('laradar:notify')->assertSuccessful();

    expect($rounds)->toHaveCount(60)
        ->and($rounds[1] - $rounds[0])->toBe(60)
        ->and(now()->getTimestamp() - $startedAt->getTimestamp())->toBe(3_600)
        ->and($this->logged)->toBe([]);
    Mail::assertSentCount(1);
});

it('leaves the work to another one', function (): void {
    config(['database.connections.other' => config('database.connections.'.config('database.default'))]);
    DB::connection('other')->select('SELECT pg_advisory_lock(5271009)');

    try {
        $this->artisan('laradar:notify --once')->expectsOutputToContain('Another laradar:notify')->assertFailed();
        $this->artisan('laradar:notify')->assertSuccessful();
    } finally {
        DB::purge('other');
    }

    expect(($this->notifier)()->ran_at)->toBeNull()
        // Once, and not in every minute of the hour.
        ->and($this->logged)->toHaveCount(1);
});

it('waits for PostgreSQL, and says so without quoting anything', function (): void {
    $default = config('database.default');
    config([
        'database.connections.unreachable' => [...config("database.connections.{$default}"), 'port' => 1],
        'database.default' => 'unreachable',
    ]);

    try {
        $this->artisan('laradar:notify --once')->assertFailed();
        expect($this->logged)->toHaveCount(1);
        $this->artisan('laradar:notify')->assertSuccessful();
    } finally {
        config(['database.default' => $default]);
    }

    // Once a minute.
    expect($this->logged)->toHaveCount(61)
        ->and(array_keys($this->logged[0][1]))->toBe(['exception', 'sqlstate']);
});

it('waits for its tables after an upgrade', function (): void {
    // An error ends the transaction of the test, so nothing can be asked afterwards.
    Schema::rename('alert_notifier', 'alert_notifier_of_later');

    $this->artisan('laradar:notify --once')->assertFailed();

    expect($this->logged[0][1]['sqlstate'])->toBe('42P01');
});

it('judges nothing while ClickHouse is silent, and still tells and looks after the install', function (): void {
    AlertFinding::factory()->create(['environment_id' => $this->environment->id]);
    AlertFinding::factory()->create(['environment_id' => $this->environment->id, 'trigger' => AlertTrigger::NoEvents, 'subject' => '', 'settled_at' => now()]);
    config(['laradar.clickhouse.port' => silentPort()]);
    app()->forgetInstance(ClickHouse::class);
    $startedAt = microtime(true);

    $this->artisan('laradar:notify --once')->assertFailed();

    expect(microtime(true) - $startedAt)->toBeLessThan(6.0)
        ->and(($this->notifier)())->ran_at->not->toBeNull()->completed_at->toBeNull()->behind_at->not->toBeNull()
        ->and(AlertFinding::query()->where('trigger', AlertTrigger::NoEvents)->sole()->ended_at)->toBeNull()
        ->and(AlertSetting::sole()->evaluated_at)->toBeNull();
    Mail::assertSentCount(1);
});

it('does not let one environment that cannot be judged keep the others from their turn', function (Closure $spoil): void {
    $other = Environment::factory()->for($this->environment->team)->create();
    ($this->watch)($other);
    ($this->throws)($other);
    $spoil($this, $this->environment);

    $this->artisan('laradar:notify --once')->assertFailed();

    expect(($this->notifier)())->ran_at->not->toBeNull()->completed_at->toBeNull()
        ->and(AlertFinding::sole()->environment_id)->toBe($other->id)
        ->and(AlertSetting::query()->whereNull('evaluated_at')->count())->toBe(0)
        ->and($this->logged)->toHaveCount(1)
        ->and(json_encode($this->logged))->not->toContain('Customer7');
})->with([
    'ClickHouse fails for it' => [fn ($test, Environment $environment) => $test->watchClickHouse(
        fn (string $sql, array $values): ?string => in_array($environment->uuid, $values, true) ? throw new RuntimeException('FaultOfCustomer7') : null,
    )],
    'a fault of our own' => [fn ($test, Environment $environment) => AlertSetting::saving(
        fn (AlertSetting $setting) => $setting->environment_id === $environment->id ? throw new LogicException('FaultOfCustomer7') : null,
    )],
]);

it('still tells of a silence beside an environment that can never be judged', function (): void {
    $silent = Environment::factory()->for($this->environment->team)->create();
    ($this->watch)($silent);
    subscribe($this->user, $silent);
    storeReceipts($silent, [[now()->subHours(25), 3]]);
    DB::table('alert_notifier')->update(['ran_at' => now()->subMinute(), 'completed_at' => now()->subHours(2)]);
    $broken = $this->environment->uuid;
    $this->watchClickHouse(fn (string $sql, array $values): ?string => in_array($broken, $values, true) ? throw new RuntimeException : null);

    foreach ([1, 2] as $round) {
        $this->artisan('laradar:notify --once')->assertFailed();
        $this->travel(1)->minutes();
    }

    expect(AlertFinding::sole())->trigger->toBe(AlertTrigger::NoEvents)->environment_id->toBe($silent->id)->confirmed_at->not->toBeNull();
    Mail::assertSentCount(1);
});

it('tells of the others when the message of one environment cannot be made', function (): void {
    $other = Environment::factory()->for($this->environment->team)->create();
    subscribe($this->user, $other);
    AlertFinding::factory()->create(['environment_id' => $this->environment->id]);
    AlertFinding::factory()->create(['environment_id' => $other->id]);
    $first = AlertFinding::query()->whereNull('settled_at')->distinct()->pluck('environment_id')->first();
    AlertMessage::creating(fn (AlertMessage $message) => $message->environment_id === $first ? throw new LogicException('FaultOfCustomer7') : null);

    $this->artisan('laradar:notify --once')->assertFailed();

    Mail::assertSentCount(1);
    expect(AlertMessage::sole()->environment_id)->not->toBe($first)
        ->and(AlertFinding::query()->whereNull('settled_at')->sole()->environment_id)->toBe($first)
        ->and(($this->notifier)())->ran_at->not->toBeNull()->completed_at->toBeNull()
        ->and($this->logged)->toHaveCount(1)->and(json_encode($this->logged))->not->toContain('Customer7');
});

it('refuses a setting that it cannot use, as the drainer does', function (string $key, string $value): void {
    config([$key => $value]);

    expect(fn () => $this->artisan('laradar:notify --once')->run())->toThrow(InvalidArgumentException::class);
})->with([['laradar.spool.min_free_bytes', '5GB'], ['laradar.retention_days', 'thirty']]);

it('says that the address of the operator is mistyped, without it', function (): void {
    config(['laradar.operator_email' => 'ops@@example']);

    $this->artisan('laradar:notify --once')->assertSuccessful();

    expect($this->logged)->toHaveCount(1)->and(json_encode($this->logged))->not->toContain('ops@');
});

it('logs nothing of what was found or of who hears of it when a mail fails', function (): void {
    AlertFinding::factory()->create(['environment_id' => $this->environment->id, 'data' => ['label' => 'FaultOfCustomer7', 'place' => '', 'count' => 1, 'group' => 'a']]);
    mailTo(fn () => throw new RuntimeException('no FaultOfCustomer7 for sam@acme.example'));

    $this->artisan('laradar:notify --once')->assertSuccessful();

    expect($this->logged)->toHaveCount(1)->and(json_encode($this->logged))->not->toContain('Customer7')->not->toContain('sam@');
});

it('writes nothing into the spool', function (): void {
    $this->acceptBatch(recentBatch());
    $this->setAsideRecords([[1, 'x']]);
    $files = fn (): array => collect(File::allFiles($this->spoolPath()))->map(fn ($file): array => [$file->getPathname(), $file->getMTime()])->all();
    $before = $files();

    $this->artisan('laradar:notify --once')->assertSuccessful();

    expect($files())->toBe($before);
});

describe('pruning', function (): void {
    it('deletes what is older than the events, with its message, and keeps what lasts', function (): void {
        $make = function (array $changes, int $daysAgo): AlertFinding {
            $message = AlertMessage::factory()->create(['environment_id' => $this->environment->id, 'created_at' => now()->subDays($daysAgo)]);
            AlertDelivery::factory()->for($message, 'message')->create(['sent_at' => now()]);

            return AlertFinding::factory()->settled($message)->create([
                'environment_id' => $this->environment->id, 'confirmed_at' => now()->subDays($daysAgo), 'hour' => now()->subDays($daysAgo), ...$changes,
            ]);
        };
        $silence = ['trigger' => AlertTrigger::NoEvents, 'subject' => '', 'data' => ['hours' => 24, 'last_event_at' => now()->subDays(41)->toJSON()]];
        $kept = [
            $make([], 29)->id,
            $make($silence, 40)->id,
            $make([...$silence, 'ended_at' => now()->subDays(29)], 45)->id,
        ];
        $make([], 31);
        $make([...$silence, 'ended_at' => now()->subDays(31)], 50);

        app(PruneAlertsAction::class)();

        expect(AlertFinding::query()->orderBy('id')->pluck('id')->all())->toBe($kept)
            ->and(AlertMessage::count())->toBe(3)->and(AlertDelivery::count())->toBe(3);

        // The silence goes on, and is not told again.
        storeReceipts($this->environment, [[now()->subDays(41), 3]]);
        DB::table('alert_notifier')->update(['ran_at' => now()]);
        $this->artisan('laradar:notify --once')->assertSuccessful();
        $this->artisan('laradar:notify --once')->assertSuccessful();
        expect(AlertFinding::count())->toBe(3);
        Mail::assertNothingSent();
    });

    it('keeps failures that are looked at again, however short the retention', function (): void {
        config(['laradar.retention_days' => 1]);
        AlertFinding::factory()->create(['environment_id' => $this->environment->id, 'confirmed_at' => now()->subHours(30)]);
        AlertFinding::factory()->create(['environment_id' => $this->environment->id, 'confirmed_at' => now()->subHours(49)]);

        app(PruneAlertsAction::class)();

        expect(AlertFinding::count())->toBe(1);
    });
});

it('ends by itself when it is told to stop', function (int $signal): void {
    $notifier = new Process([PHP_BINARY, 'artisan', 'laradar:notify'], base_path(), [
        // In `testing`, Laravel does not listen to signals.
        'APP_ENV' => 'local',
        'DB_DATABASE' => DB::connection()->getDatabaseName(),
        'CLICKHOUSE_DATABASE' => config('laradar.clickhouse.database'),
        'LARADAR_SPOOL_PATH' => $this->spoolPath(),
        'LOG_CHANNEL' => 'stderr',
    ]);
    config(['database.connections.other' => config('database.connections.'.config('database.default'))]);
    $ranAt = fn (): ?string => DB::connection('other')->table('alert_notifier')->value('ran_at');
    $notifier->start();

    try {
        $giveUpAt = microtime(true) + 30;

        while ($ranAt() === null && $notifier->isRunning() && microtime(true) < $giveUpAt) {
            usleep(50_000);
        }

        expect($ranAt())->not->toBeNull($notifier->getErrorOutput());

        $notifier->signal($signal);
        $toldAt = microtime(true);
        $notifier->wait();

        expect($notifier->hasBeenSignaled())->toBeFalse()
            ->and($notifier->getExitCode())->toBe(0, $notifier->getErrorOutput())
            ->and(microtime(true) - $toldAt)->toBeLessThan(5.0);
    } finally {
        $notifier->stop(0);
        DB::connection('other')->table('alert_notifier')->update(['ran_at' => null, 'completed_at' => null, 'behind_at' => null]);
        DB::purge('other');
    }
})->with(['SIGTERM' => SIGTERM, 'SIGINT' => SIGINT]);
