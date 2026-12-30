<?php

declare(strict_types=1);

/*
 * Plays the app hosts of a load test, watches the spool, and decides whether the run passed. Started by run.sh:
 *
 *   php send.php <address of Laradar> <seconds to measure>
 *
 * The rule, which must never be changed after seeing a result. It is explained in README.md:
 *
 *   (a) at least LEAST_RATE events a second were confirmed over the measured time;
 *   (b) in the last 30 seconds, the most waiting batches were at most MOST_EXTRA_FILES above the most in the
 *       first 30 measured seconds, and the oldest was at most MOST_EXTRA_SECONDS older;
 *   (c) of each type, the stored rows and the events in the hourly summary equal those confirmed, and so do all
 *       events in the receipts.
 */

use App\Actions\Auth\CreateUserAction;
use App\Actions\Environments\CreateEnvironmentAction;
use App\DTOs\Auth\CreateUserDto;
use App\DTOs\Environments\CreateEnvironmentDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;
use App\Services\Spool\SpoolStatus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const LEAST_RATE = 6_000;
const MOST_EXTRA_FILES = 10;
const MOST_EXTRA_SECONDS = 5;

const HOSTS = 20;
const RECORDS_PER_BATCH = 3_100;
// Part of the rule. How many of the records of a batch are of each type.
const MIX = [
    'query' => 1_240, 'cache_event' => 620, 'request' => 310, 'log' => 310, 'job_attempt' => 155, 'queued_job' => 124,
    'outgoing_request' => 93, 'user' => 62, 'notification' => 47, 'mail' => 46, 'exception' => 31, 'command' => 31,
    'scheduled_task' => 31,
];
const SECONDS_BETWEEN_BATCHES = 10;
const SETTLING_SECONDS = 60;
const WINDOW_SECONDS = 30;
const SECONDS_BETWEEN_LOOKS = 0.25;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

$fail = function (string $message): never {
    fwrite(STDERR, "   FAILED: {$message}\n");
    exit(1);
};

[, $address, $measuredSeconds] = $argv;
$end = SETTLING_SECONDS + (int) $measuredSeconds;

if (! str_starts_with((string) config('laradar.clickhouse.database'), 'laradar_load_')
    || ! str_starts_with(DB::connection()->getDatabaseName(), 'laradar_load_')) {
    $fail("refusing to send events to a database that is not a load test's own");
}

$user = app(CreateUserAction::class)(new CreateUserDto('Tester', 'tester@example.com', 'Testers', Str::random(20)));
$environment = app(CreateEnvironmentAction::class)($user->teams()->sole(), new CreateEnvironmentDto('Load', 'Testing'));

$one = fn (array $values): mixed => $values[array_rand($values)];

$fields = fn (string $type, int $number, string $userId): array => match ($type) {
    'query' => ['sql' => 'select * from "table_'.random_int(1, 200).'" where "id" = ?', 'connection' => 'pgsql'],
    'cache_event' => ['event' => $one(['hit', 'hit', 'hit', 'miss', 'write', 'delete']), 'key' => 'product:'.random_int(1, 2_000)],
    'request' => [
        'method' => 'GET',
        'domain' => '',
        'path' => '/pages/'.random_int(1, 200).'/{item}',
        'status' => $one([200, 200, 200, 200, 302, 404, 500]),
        ...($number < MIX['user'] ? ['user' => $userId] : []),
    ],
    'log' => [
        'level' => $one(['info', 'info', 'warning', 'error']),
        'message' => 'Order '.random_int(1, 1_000_000).' was handled',
        'context' => ['order' => random_int(1, 1_000_000), 'step' => 'payment'],
        'execution_type' => 'request',
        'execution_name' => 'GET /pages/{item}',
    ],
    'job_attempt' => [
        'job_id' => (string) Str::uuid(),
        'class' => 'App\\Jobs\\Job'.random_int(1, 50),
        'queue' => $one(['default', 'mail']),
        'outcome' => $one(['processed', 'processed', 'processed', 'released', 'failed']),
    ],
    'queued_job' => ['job_id' => (string) Str::uuid(), 'class' => 'App\\Jobs\\Job'.random_int(1, 50), 'queue' => $one(['default', 'mail'])],
    'outgoing_request' => ['host' => 'api'.random_int(1, 20).'.example.com', 'status' => $one([200, 200, 200, 404, 500, 0])],
    'user' => ['id' => $userId, 'name' => "User {$number}", 'username' => "user{$number}@example.com"],
    'notification' => ['class' => 'App\\Notifications\\Notification'.random_int(1, 20), 'channel' => $one(['mail', 'database'])],
    'mail' => ['class' => 'App\\Mail\\Mail'.random_int(1, 20)],
    'exception' => [
        'class' => 'App\\Exceptions\\Exception'.random_int(1, 30),
        'message' => 'Order '.random_int(1, 1_000_000).' failed',
        'file' => 'app/Actions/PlaceOrder.php',
        'line' => random_int(1, 100),
        'handled' => $one([true, false]),
        'user' => $userId,
    ],
    'command' => ['name' => 'orders:command-'.random_int(1, 30), 'outcome' => $one(['successful', 'successful', 'failed'])],
    'scheduled_task' => ['name' => 'orders:task-'.random_int(1, 30), 'expression' => '* * * * *', 'outcome' => $one(['processed', 'failed'])],
};

$batch = function () use ($fields): string {
    $lines = '';
    // The users of this batch alone.
    $users = Str::random(12);

    foreach (MIX as $type => $records) {
        for ($number = 0; $number < $records; $number++) {
            $lines .= json_encode([
                'v' => 1,
                'type' => $type,
                'timestamp' => (int) (microtime(true) * 1_000_000),
                'trace_id' => $id = (string) Str::uuid7(),
                'execution_id' => $id,
                // Other types ignore it, as every field that they do not know.
                'duration' => random_int(500, 2_000_000),
                ...$fields($type, $number, "{$users}-{$number}"),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
        }
    }

    return gzencode($lines);
};

$request = function (string $body) use ($address, $environment): CurlHandle {
    $handle = curl_init("{$address}/api/v1/ingest");
    curl_setopt_array($handle, [
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer {$environment->token}",
            'Laradar-Batch-Id: '.Str::uuid7(),
            'Laradar-Content-SHA256: '.hash('sha256', $body),
            'Content-Type: application/gzip',
            // Otherwise curl waits a second for an answer that PHP's own server never gives.
            'Expect:',
        ],
    ]);

    return $handle;
};

$status = app(SpoolStatus::class);
$transfers = curl_multi_init();
$busy = [];
$confirmed = 0;
$confirmedWhileMeasured = 0;

/** @var array<int, array{files: int, age: int, events: int}> $windows the highest figures of each 30 seconds */
$windows = [];

// Staggered, so that a batch leaves every half second.
$due = array_map(fn (int $host): float => $host * SECONDS_BETWEEN_BATCHES / HOSTS, range(0, HOSTS - 1));

$start = microtime(true);
$nextLook = 0.0;

printf("   %d hosts send %d events every %d seconds: %d a second\n", HOSTS, RECORDS_PER_BATCH, SECONDS_BETWEEN_BATCHES,
    HOSTS * RECORDS_PER_BATCH / SECONDS_BETWEEN_BATCHES);
echo "   seconds      confirmed/s   most waiting batches   oldest\n";

while (($now = microtime(true) - $start) < $end || $busy !== []) {
    if ($now < $end) {
        foreach ($due as $host => $time) {
            // Like the watcher, a host sends one batch at a time.
            if ($now >= $time && ! in_array($host, $busy, true)) {
                $handle = $request($batch());
                curl_multi_add_handle($transfers, $handle);
                $busy[spl_object_id($handle)] = $host;
                $due[$host] += SECONDS_BETWEEN_BATCHES;
                break;
            }
        }
    }

    curl_multi_exec($transfers, $running);

    while (($done = curl_multi_info_read($transfers)) !== false) {
        $handle = $done['handle'];
        $code = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        if ($code !== 202) {
            $fail("a batch was answered with {$code}: ".curl_error($handle));
        }

        $seconds = microtime(true) - $start;
        $confirmed += RECORDS_PER_BATCH;

        if ($seconds >= SETTLING_SECONDS && $seconds < $end) {
            $confirmedWhileMeasured += RECORDS_PER_BATCH;
        }

        if ($seconds < $end) {
            $window = intdiv((int) $seconds, WINDOW_SECONDS);
            $windows[$window] ??= ['files' => 0, 'age' => 0, 'events' => 0];
            $windows[$window]['events'] += RECORDS_PER_BATCH;
        }

        unset($busy[spl_object_id($handle)]);
        curl_multi_remove_handle($transfers, $handle);
    }

    $now = microtime(true) - $start;

    if ($now >= $nextLook && $now < $end) {
        $look = $status->read();
        $window = intdiv((int) $now, WINDOW_SECONDS);
        $windows[$window] ??= ['files' => 0, 'age' => 0, 'events' => 0];
        $windows[$window]['files'] = max($windows[$window]['files'], $look->waiting);
        $windows[$window]['age'] = max($windows[$window]['age'], $look->oldestAgeSeconds ?? 0);
        $nextLook = $now + SECONDS_BETWEEN_LOOKS;
    }

    curl_multi_select($transfers, 0.01);
}

foreach ($windows as $window => $figures) {
    printf("   %3d to %3d   %11s   %20d   %4d s\n", $window * WINDOW_SECONDS, ($window + 1) * WINDOW_SECONDS,
        number_format($figures['events'] / WINDOW_SECONDS), $figures['files'], $figures['age']);
}

$deadline = microtime(true) + 60;

while ($status->read()->waiting > 0 && microtime(true) < $deadline) {
    usleep(250_000);
}

$scope = EventScope::forEnvironment($environment);
$select = fn (string $table, string $column, string $clauses = ''): array => array_column(
    app(ClickHouse::class)->select($scope, $table, ["{$column} AS total", $clauses === '' ? "'' AS source" : 'source'], $clauses),
    'total', 'source',
);
$rows = fn (string $table, string $column = 'count()'): int => (int) $select($table, $column)[''];
$batches = intdiv($confirmed, RECORDS_PER_BATCH);
$summary = array_map(intval(...), $select('event_rollups', 'sum(events)', 'GROUP BY source'));

// By what is compared: the events confirmed, the rows, and the source of the summary, if there is one.
$compared = [];

foreach (array_diff_key(MIX, ['queued_job' => 0, 'job_attempt' => 0]) as $type => $records) {
    $table = match ($type) {
        'cache_event' => 'cache_events',
        'user' => 'user_details',
        default => "{$type}_events",
    };
    $compared[$type] = [$batches * $records, $rows($table), $type === 'user' ? null : $summary[$type] ?? 0];
}

// The summary does not tell queued jobs and attempts apart by source, but by outcome.
$queued = (int) ($select('event_rollups', "sumIf(events, outcome = 'queued')", "AND source = 'job' GROUP BY source")['job'] ?? 0);
$compared['queued_job'] = [$batches * MIX['queued_job'], $rows('queued_job_events'), $queued];
$compared['job_attempt'] = [$batches * MIX['job_attempt'], $rows('job_attempt_events'), ($summary['job'] ?? 0) - $queued];
$compared['signed in'] = [
    $batches * (MIX['user'] + MIX['exception']),
    $rows('request_events', "countIf(user != '')") + $rows('exception_events', "countIf(user != '')"),
    $summary['user'] ?? 0,
];
$received = $rows('ingest_receipts', 'sum(event_count)');

echo "   type                 confirmed          rows       summary\n";

foreach ($compared as $name => [$sent, $stored, $summarised]) {
    printf("   %-16s %13s %13s %13s\n", $name, number_format($sent), number_format($stored),
        $summarised === null ? 'none' : number_format($summarised));
}

$different = array_keys(array_filter($compared, fn (array $figures): bool => $figures[1] !== $figures[0]
    || ($figures[2] ?? $figures[0]) !== $figures[0]));

$first = $windows[intdiv(SETTLING_SECONDS, WINDOW_SECONDS)];
$last = $windows[array_key_last($windows)];
$rate = $confirmedWhileMeasured / (int) $measuredSeconds;

$rules = [
    sprintf('(a) %s events a second were confirmed over %d seconds, and at least %s are needed', number_format($rate),
        $measuredSeconds, number_format(LEAST_RATE)) => $rate >= LEAST_RATE,
    sprintf('(b) at the end at most %d batches waited, the oldest %d s; at the beginning %d and %d s', $last['files'],
        $last['age'], $first['files'], $first['age']) => $last['files'] <= $first['files'] + MOST_EXTRA_FILES
        && $last['age'] <= $first['age'] + MOST_EXTRA_SECONDS,
    sprintf('(c) %s events were confirmed, and the receipts hold %s; rows or summary differ for: %s', number_format($confirmed),
        number_format($received), implode(', ', $different) ?: 'no type') => $received === $confirmed && $different === [],
];

foreach ($rules as $figures => $passed) {
    echo '   ', $passed ? 'ok' : 'FAILED', ": {$figures}\n";
}

exit(in_array(false, $rules, true) ? 1 : 0);
