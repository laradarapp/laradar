<?php

declare(strict_types=1);

use App\Models\AlertDelivery;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use App\Models\AlertRule;
use App\Models\AlertSetting;
use App\Models\Environment;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Process\Process;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * The content of a sample file from the format specification in tests/Formats.
 */
function formatFixture(string $name): string
{
    return file_get_contents(base_path("tests/Formats/fixtures/{$name}"));
}

/**
 * The golden batch, or other samples, with the timestamps of each sample moved by the same amount, so that its first
 * record is one minute old. Use it wherever records are stored: ClickHouse deletes events past the retention, and the
 * fixture ages.
 */
function recentBatch(string ...$names): string
{
    $lines = [];

    foreach ($names ?: ['batch.ndjson'] as $name) {
        $records = array_map(
            fn (string $line): stdClass => json_decode($line, flags: JSON_THROW_ON_ERROR),
            explode("\n", trim(formatFixture($name))),
        );
        $shift = (int) now()->subMinute()->getPreciseTimestamp(6) - $records[0]->timestamp;

        foreach ($records as $record) {
            $lines[] = json_encode([...(array) $record, 'timestamp' => $record->timestamp + $shift]);
        }
    }

    return gzencode(implode("\n", $lines)."\n");
}

/**
 * One request record of the current time, as a line of a batch.
 *
 * @param  array<string, mixed>  $changes
 */
function requestRecord(array $changes = []): string
{
    return json_encode([
        ...json_decode(formatFixture('chunk-no-final-newline.ndjson'), true, flags: JSON_THROW_ON_ERROR),
        'timestamp' => (int) now()->getPreciseTimestamp(6),
        ...$changes,
    ]);
}

/**
 * One record of any type and of the current time, as a line of a batch. The rest is as in the first sample of the type.
 *
 * @param  array<string, mixed>  $changes
 */
function eventRecord(string $type, array $changes = []): string
{
    foreach (explode("\n", trim(formatFixture('chunk-all-types.ndjson').formatFixture('chunk-background.ndjson'))) as $line) {
        $record = json_decode($line, flags: JSON_THROW_ON_ERROR);

        if ($record->type === $type) {
            return json_encode([...(array) $record, 'timestamp' => (int) now()->getPreciseTimestamp(6), ...$changes]);
        }
    }

    throw new InvalidArgumentException("There is no sample of the type {$type}.");
}

/**
 * Opens an event page as the browser does: first the page, then the figures that it asks for afterwards.
 *
 * @param  string  $group  of the figures
 * @return array<string, mixed> its props
 */
function eventPage(User $user, string $url, string $group = 'figures'): array
{
    $props = [];

    test()->actingAs($user)->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props, $group): void {
        $props = $page->missing('summary')->missing('chart')->missing('table')->toArray()['props'];

        $page->loadDeferredProps($group, function (AssertableInertia $page) use (&$props): void {
            $props = [...$props, ...$page->toArray()['props']];
        });
    });

    return $props;
}

/**
 * For how many seconds this client waited for its last answer at most.
 */
function clickHouseTimeout(ClickHouse $clickHouse): int
{
    return (int) (new ReflectionProperty(ClickHouse::class, 'client'))->getValue($clickHouse)->getTimeout();
}

/**
 * Stores records as the watcher and the drainer do.
 *
 * @param  list<string>  $records
 */
function storeRecords(Environment $environment, array $records): void
{
    test()->acceptBatch(gzencode(implode("\n", $records)), $environment->uuid);
    test()->artisan('laradar:drain --once')->assertSuccessful();
}

/**
 * Stores receipts as if batches had arrived at these times.
 *
 * @param  list<array{DateTimeInterface, int}>  $batches  when each was stored, and its number of events
 */
function storeReceipts(Environment $environment, array $batches): void
{
    app(ClickHouse::class)->insert('ingest_receipts', array_map(fn (array $batch): array => [
        'environment_uuid' => $environment->uuid,
        'batch_id' => (string) Str::uuid7(),
        'event_count' => $batch[1],
        'received_at' => $batch[0]->format('Y-m-d H:i:s.v'),
    ], $batches), Str::uuid7().':ingest_receipts');
}

/**
 * A browser with cookies of its own, whose session is stored in the database as in production. Use several where one
 * person's session matters to another's.
 */
function browser(): object
{
    config(['session.driver' => 'database']);

    return new class
    {
        /** @var array<string, string> as received, so encrypted */
        private array $cookies = [];

        /**
         * @param  array<string, string>  $headers
         */
        public function get(string $uri, array $headers = []): TestResponse
        {
            return $this->send('GET', $uri, headers: $headers);
        }

        /**
         * @param  array<string, mixed>  $data
         */
        public function post(string $uri, array $data = []): TestResponse
        {
            return $this->send('POST', $uri, $data);
        }

        /**
         * @param  array<string, mixed>  $data
         * @param  array<string, string>  $headers
         */
        public function send(string $method, string $uri, array $data = [], array $headers = []): TestResponse
        {
            // Each of these keeps the user or the session of the request before, which may be another browser's.
            Auth::forgetGuards();
            Session::forgetDrivers();
            app()->forgetInstance('session.store');
            app()->forgetInstance('redirect');

            $server = [];

            foreach ($headers as $name => $value) {
                $server['HTTP_'.strtr(strtoupper($name), '-', '_')] = $value;
            }

            $response = test()->call($method, $uri, $data, $this->cookies, server: $server);

            foreach ($response->headers->getCookies() as $cookie) {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }

            return $response;
        }
    };
}

/**
 * @return list<string> what the sessions table holds, decoded from base64, in which nothing could be found
 */
function sessionPayloads(): array
{
    return DB::table('sessions')->pluck('payload')->map(fn (string $payload): string => base64_decode($payload, true))->all();
}

/**
 * What an authenticator app shows for a secret, now or some steps of 30 seconds later.
 */
function twoFactorCode(string $secret, int $steps = 0): string
{
    return app(Google2FA::class)->oathTotp($secret, intdiv(now()->getTimestamp(), 30) + $steps);
}

/**
 * Mail counts as on, and is kept for Mail::assertSent().
 */
function mailOn(): void
{
    config(['mail.default' => 'smtp']);
    Mail::fake();
}

/**
 * Stands still in the middle of an hour that is over, by default the one before this. Alerts are judged by the clock hour, which must not end during a
 * test, and ClickHouse keeps only what is recent by its own clock.
 *
 * @return CarbonImmutable the start of that hour
 */
function freezeWithinHour(int $hoursAgo = 1): CarbonImmutable
{
    $hour = CarbonImmutable::now('UTC')->startOfHour()->subHours($hoursAgo);
    test()->travelTo($hour->addMinutes(30));

    return $hour;
}

/**
 * An eventRecord() of a given time.
 *
 * @param  array<string, mixed>  $changes
 */
function recordAt(DateTimeInterface $time, string $type, array $changes = []): string
{
    return eventRecord($type, ['timestamp' => $time->getTimestamp() * 1_000_000, ...$changes]);
}

/**
 * Something in every table of alerts: one person has the environment switched on and waits for a message with one finding.
 */
function storeAlerts(Environment $environment, User $user): AlertDelivery
{
    AlertSetting::factory()->create(['environment_id' => $environment->id]);
    AlertRule::factory()->create(['environment_id' => $environment->id]);
    subscribe($user, $environment);
    $message = AlertMessage::factory()->create(['environment_id' => $environment->id]);
    AlertFinding::factory()->settled($message)->create(['environment_id' => $environment->id]);

    return AlertDelivery::factory()->create(['message_id' => $message->id, 'user_id' => $user->id]);
}

/**
 * @return array<string, int> how many rows the tables of alerts have, without that of the notifier
 */
function alertRows(): array
{
    $tables = ['alert_settings', 'alert_rules', 'alert_subscriptions', 'alert_findings', 'alert_messages', 'alert_deliveries'];

    return array_combine($tables, array_map(fn (string $table): int => DB::table($table)->count(), $tables));
}

/**
 * Switches the alerts of an environment on for somebody, whether or not they are in its team.
 */
function subscribe(User $user, Environment ...$environments): void
{
    DB::table('alert_subscriptions')->insert(array_map(fn (Environment $environment): array => [
        'environment_id' => $environment->id, 'user_id' => $user->id, 'created_at' => now(),
    ], $environments));
}

/**
 * A local port that accepts connections and never answers, until the end of the test.
 */
function silentPort(): int
{
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $port = parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT);
    // It closes as soon as nothing refers to it.
    test()->{"silentPort{$port}"} = $server;

    return $port;
}

/**
 * Mail counts as on, and goes to a function in place of a server. It gets the mail as text, and may throw as a server fails.
 *
 * @param  Closure(string): mixed  $take
 */
function mailTo(Closure $take): void
{
    config(['mail.default' => 'ours', 'mail.mailers.ours' => ['transport' => 'ours']]);
    Mail::swap($manager = new MailManager(app()));
    $manager->extend('ours', fn () => new class($take) extends AbstractTransport
    {
        public function __construct(private readonly Closure $take)
        {
            parent::__construct();
        }

        public function __toString(): string
        {
            return 'ours';
        }

        protected function doSend(SentMessage $message): void
        {
            ($this->take)($message->toString());
        }
    });
}

/**
 * Lets mail go to a small server of the test's own, and gives the directory in which it keeps what it took.
 *
 * @param  string  $mode  see tests/EndToEnd/smtp.php
 */
function smtpServer(string $mode = 'accept'): string
{
    $directory = test()->spoolPath(uniqid('mails-'));
    File::ensureDirectoryExists($directory);
    $server = new Process([PHP_BINARY, base_path('tests/EndToEnd/smtp.php'), '0', $directory, $mode]);
    $server->start();
    $server->waitUntil(fn (string $type, string $output): bool => str_contains($output, "\n"));
    // It ends as soon as nothing refers to it.
    test()->{'smtpServer'.spl_object_id($server)} = $server;

    config([
        'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => (int) $server->getOutput(),
        'mail.mailers.smtp.username' => null, 'mail.mailers.smtp.timeout' => 1,
    ]);
    Mail::purge('smtp');

    return $directory;
}

/**
 * Runs several attempts at the same moment, each in a process and on a connection of its own: all of them wait for the
 * lock of one row, which is then let go. What a lock promises cannot be shown on one connection.
 *
 * Unlike everywhere else the rows are committed, or the other connections could not see them. All that is committed is
 * deleted at the end. While the closures run, the default connection is one that sees these rows.
 *
 * @param  Closure(): array{Model, list<Closure(): mixed>}  $prepare  stores the rows, and gives the model whose row is the
 *                                                                    lock and the attempts. An attempt must read its
 *                                                                    models itself: those from here use this connection
 * @param  Closure(list<string>): void  $assert  gets for each attempt "done", or the class of what it threw
 */
function atTheSameMoment(Closure $prepare, Closure $assert): void
{
    withCommittedRows(function () use ($prepare, $assert): void {
        $children = [];

        try {
            [$lock, $attempts] = $prepare();

            DB::beginTransaction();
            DB::table($lock->getTable())->where($lock->getKeyName(), $lock->getKey())->lockForUpdate()->sole();

            foreach ($attempts as $attempt) {
                $pipe = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
                $child = pcntl_fork();

                if ($child === 0) {
                    attemptAndDie($attempt, $pipe[1]);
                }

                fclose($pipe[1]);
                stream_set_timeout($pipe[0], 20);
                $children[$child] = $pipe[0];
            }

            $waiting = function (): int {
                // Within a transaction PostgreSQL would otherwise repeat its first answer.
                DB::select('SELECT pg_stat_clear_snapshot()');

                return DB::scalar(
                    "SELECT count(*) FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'",
                );
            };
            $giveUpAt = microtime(true) + 10;

            while (($number = $waiting()) < count($attempts) && microtime(true) < $giveUpAt) {
                usleep(10_000);
            }

            expect($number)->toBe(count($attempts), 'Not every attempt waited for the lock.');

            DB::commit();

            $assert(array_map(fn ($pipe): string => (string) stream_get_contents($pipe), array_values($children)));
        } finally {
            DB::rollBack(0);

            foreach (array_keys($children) as $child) {
                posix_kill($child, SIGKILL);
                pcntl_waitpid($child, $status);
            }
        }
    });
}

/**
 * Runs a test on a default connection whose rows other processes see, and deletes all rows that it stored. A process that it
 * forks has to take the connection "attempt".
 */
function withCommittedRows(Closure $run): void
{
    $default = config('database.default');
    $settings = config("database.connections.{$default}");
    config([
        'database.connections.committed' => $settings,
        'database.connections.attempt' => $settings,
        'database.default' => 'committed',
    ]);

    try {
        $run();
    } finally {
        try {
            deleteCommittedRows();
        } finally {
            // Whatever failed, the next test must not commit what it stores.
            config(['database.default' => $default]);
            DB::purge('committed');
        }
    }
}

function deleteCommittedRows(): void
{
    // In this order, because an environment keeps its team from being deleted.
    // What alerts hold of an environment goes with it, and what is about the install does not.
    foreach (['environments', 'teams', 'users', 'password_reset_tokens', 'sessions', 'cache', 'alert_findings', 'alert_messages'] as $table) {
        DB::table($table)->delete();
    }

    DB::table('alert_notifier')->update(['ran_at' => null, 'completed_at' => null, 'behind_at' => null]);
}

/**
 * Ends by SIGKILL like the drainers of DrainRecoveryTest: a normal exit would close the connections it shares with the
 * test.
 *
 * @param  resource  $pipe
 */
function attemptAndDie(Closure $attempt, $pipe): never
{
    try {
        config(['database.default' => 'attempt']);
        $attempt();
        $result = 'done';
    } catch (Throwable $exception) {
        $result = $exception::class;
    }

    fwrite($pipe, $result);
    posix_kill(posix_getpid(), SIGKILL);
    exit(98);
}
