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
 *   (c) the stored rows, the events in the hourly summary and those in the receipts equal those confirmed.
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

$batch = function (): string {
    $lines = '';

    for ($record = 0; $record < RECORDS_PER_BATCH; $record++) {
        $lines .= json_encode([
            'v' => 1,
            'type' => 'request',
            'timestamp' => (int) (microtime(true) * 1_000_000),
            'trace_id' => $id = (string) Str::uuid7(),
            'execution_id' => $id,
            'duration' => random_int(500, 2_000_000),
            'method' => 'GET',
            'domain' => '',
            'path' => '/pages/'.random_int(1, 200).'/{item}',
            'status' => [200, 200, 200, 200, 302, 404, 500][random_int(0, 6)],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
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
$stored = array_map(
    fn (string $table, string $column): int => (int) app(ClickHouse::class)->select($scope, $table, ["{$column} AS total"], '')[0]['total'],
    ['request_events', 'event_rollups', 'ingest_receipts'],
    ['count()', 'sum(events)', 'sum(event_count)'],
);

$first = $windows[intdiv(SETTLING_SECONDS, WINDOW_SECONDS)];
$last = $windows[array_key_last($windows)];
$rate = $confirmedWhileMeasured / (int) $measuredSeconds;

$rules = [
    sprintf('(a) %s events a second were confirmed over %d seconds, and at least %s are needed', number_format($rate),
        $measuredSeconds, number_format(LEAST_RATE)) => $rate >= LEAST_RATE,
    sprintf('(b) at the end at most %d batches waited, the oldest %d s; at the beginning %d and %d s', $last['files'],
        $last['age'], $first['files'], $first['age']) => $last['files'] <= $first['files'] + MOST_EXTRA_FILES
        && $last['age'] <= $first['age'] + MOST_EXTRA_SECONDS,
    sprintf('(c) %s events were confirmed; rows, summary and receipts hold %s', number_format($confirmed),
        implode(', ', array_map(number_format(...), $stored))) => array_unique([$confirmed, ...$stored]) === [$confirmed],
];

foreach ($rules as $figures => $passed) {
    echo '   ', $passed ? 'ok' : 'FAILED', ": {$figures}\n";
}

exit(in_array(false, $rules, true) ? 1 : 0);
