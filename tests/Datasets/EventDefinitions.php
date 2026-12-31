<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\CacheDefinition;
use App\Services\ClickHouse\Definitions\CommandDefinition;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\ExceptionDefinition;
use App\Services\ClickHouse\Definitions\JobDefinition;
use App\Services\ClickHouse\Definitions\LogDefinition;
use App\Services\ClickHouse\Definitions\MailDefinition;
use App\Services\ClickHouse\Definitions\NotificationDefinition;
use App\Services\ClickHouse\Definitions\OutgoingRequestDefinition;
use App\Services\ClickHouse\Definitions\QueryDefinition;
use App\Services\ClickHouse\Definitions\RequestDefinition;
use App\Services\ClickHouse\Definitions\ScheduledTaskDefinition;
use App\Services\ClickHouse\Definitions\UserDefinition;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Each event type adds its definition and, for every table it is computed from, the columns of a row of a given group
 * and number. Rows of one group share their labels, and differ in everything else.
 *
 * @return array<string, array{EventDefinition, array<string, Closure(int, int): array<string, mixed>>}>
 */
function eventDefinitions(): array
{
    $statuses = [200, 404, 302, 500, 101, 204, 99, 599];

    return [
        'requests' => [new RequestDefinition, ['request_events' => fn (int $group, int $number): array => [
            'method' => $group % 2 === 0 ? 'GET' : 'POST',
            'domain' => $group % 3 === 0 ? 'api.example.com' : '',
            'path' => "/items/{$group}",
            'status' => $statuses[$number % 8],
            'duration' => ($group * 37 + $number * 1_009) % 5_000,
            'user' => (string) ($number % 4 ?: ''),
        ]]],
        'queries' => [new QueryDefinition, ['query_events' => fn (int $group, int $number): array => [
            'sql' => "select {$group}",
            'connection' => $group % 2 === 0 ? 'pgsql' : 'mysql',
            'duration' => ($group * 37 + $number * 1_009) % 5_000,
        ]]],
        'outgoing requests' => [new OutgoingRequestDefinition, ['outgoing_request_events' => fn (int $group, int $number): array => [
            'host' => "{$group}.example.com",
            'status' => $number % 5 === 4 ? 0 : $statuses[$number % 8],
            'duration' => ($group * 37 + $number * 1_009) % 5_000,
        ]]],
        'cache' => [new CacheDefinition, ['cache_events' => fn (int $group, int $number): array => [
            'key' => "key:{$group}",
            // The seventh group is never read.
            'event' => ['write', 'delete', 'write_failed', 'delete_failed', 'hit', 'miss', 'hit'][$number % ($group === 7 ? 4 : 7)],
        ]]],
        'exceptions' => [new ExceptionDefinition, ['exception_events' => fn (int $group, int $number): array => [
            'class' => "App\\Exceptions\\E{$group}",
            'message' => 'Message '.($number * 7 % 10),
            'file' => 'app/Service.php',
            'line' => $group,
            'handled' => (int) ($number % 3 !== 0),
            'user' => (string) ($number % 4 ?: ''),
            // Two exceptions that differ in nothing but their message have no fixed order.
            'execution_id' => (string) $number,
        ]]],
        'users' => [new UserDefinition, [
            'request_events' => fn (int $group, int $number): array => [
                'user' => (string) $group, 'duration' => ($group * 37 + $number * 1_009) % 5_000,
            ],
            'exception_events' => fn (int $group, int $number): array => ['user' => (string) $group],
        ]],
        'logs' => [new LogDefinition, ['log_events' => fn (int $group, int $number): array => [
            'level' => ['info', 'ERROR', 'warning', 'debug', 'alert', 'custom'][$number % 6],
            'message' => "Line {$number} of {$group}",
            'context' => '{}',
        ]]],
        'jobs' => [new JobDefinition, [
            'queued_job_events' => fn (int $group, int $number): array => [
                'class' => "App\\Jobs\\J{$group}", 'queue' => $group % 2 === 0 ? 'default' : 'payments',
            ],
            'job_attempt_events' => fn (int $group, int $number): array => [
                'class' => "App\\Jobs\\J{$group}",
                'queue' => $group % 2 === 0 ? 'default' : 'payments',
                'outcome' => ['processed', 'processed', 'released', 'failed'][$number % 4],
                'duration' => ($group * 37 + $number * 1_009) % 5_000,
            ],
        ]],
        'commands' => [new CommandDefinition, ['command_events' => fn (int $group, int $number): array => [
            'name' => "orders:command-{$group}",
            'outcome' => $number % 4 === 3 ? 'failed' : 'successful',
            'duration' => ($group * 37 + $number * 1_009) % 5_000,
        ]]],
        'scheduled tasks' => [new ScheduledTaskDefinition, ['scheduled_task_events' => fn (int $group, int $number): array => [
            'name' => "orders:task-{$group}",
            'expression' => $group % 2 === 0 ? '* * * * *' : '0 3 * * *',
            // The last two of every five ran in the background.
            'outcome' => ['skipped', 'processed', 'failed', 'processed', 'failed'][$number % 5],
            'is_timed' => (int) in_array($number % 5, [1, 2], true),
            'duration' => in_array($number % 5, [1, 2], true) ? ($group * 37 + $number * 1_009) % 5_000 : 0,
        ]]],
        'mail' => [new MailDefinition, ['mail_events' => fn (int $group, int $number): array => [
            'class' => "App\\Mail\\M{$group}",
            'duration' => ($group * 37 + $number * 1_009) % 5_000,
        ]]],
        'notifications' => [new NotificationDefinition, ['notification_events' => fn (int $group, int $number): array => [
            'class' => "App\\Notifications\\N{$group}",
            'channel' => $group % 2 === 0 ? 'mail' : 'slack',
            'duration' => ($group * 37 + $number * 1_009) % 5_000,
        ]]],
    ];
}

dataset('event definitions', eventDefinitions());

dataset('grouped event definitions', Arr::except(eventDefinitions(), ['logs']));

/**
 * Stores the rows of some groups in every table of a definition, in one insert for each table.
 *
 * @param  array<string, Closure(int, int): array<string, mixed>>  $tables
 * @param  array<int, int>  $counts  the number of rows by group
 * @param  Closure(int): DateTimeInterface  $time  of a row by its number
 */
function storeEventGroups(string $environmentUuid, array $tables, array $counts, Closure $time): void
{
    foreach ($tables as $table => $columns) {
        $rows = [];

        foreach ($counts as $group => $count) {
            for ($number = 0; $number < $count; $number++) {
                $rows[] = [
                    'environment_uuid' => $environmentUuid,
                    ...($table === 'log_events' ? [] : ['group_hash' => md5((string) $group)]),
                    'timestamp' => $time($number)->format('Y-m-d H:i:s.u'),
                    ...$columns($group, $number),
                ];
            }
        }

        app(ClickHouse::class)->insert($table, $rows, Str::uuid7().":{$table}");
    }
}

/**
 * Stores jobs of one group: a number that were queued, and attempts that were processed, by their duration.
 *
 * @param  list<int>  $durations  in microseconds
 */
function storeJobs(string $environmentUuid, int $group, int $queued, array $durations): void
{
    $job = ['class' => "App\\Jobs\\J{$group}", 'queue' => 'default'];

    if ($queued > 0) {
        storeEventGroups($environmentUuid, ['queued_job_events' => fn (): array => $job], [$group => $queued], fn (): DateTimeInterface => now());
    }

    if ($durations !== []) {
        storeEventGroups($environmentUuid, ['job_attempt_events' => fn (int $group, int $number): array => [
            ...$job, 'outcome' => 'processed', 'duration' => $durations[$number],
        ]], [$group => count($durations)], fn (): DateTimeInterface => now());
    }
}

/**
 * Stores runs of one scheduled task, each a minute older than the one before.
 *
 * @param  list<array{string, ?int}>  $runs  the outcome, and the duration in microseconds if there is one
 */
function storeTaskRuns(string $environmentUuid, int $group, array $runs): void
{
    storeEventGroups($environmentUuid, ['scheduled_task_events' => fn (int $group, int $number): array => [
        'name' => "orders:task-{$group}",
        'expression' => '* * * * *',
        'outcome' => $runs[$number][0],
        'is_timed' => (int) ($runs[$number][1] !== null),
        'duration' => $runs[$number][1] ?? 0,
    ]], [$group => count($runs)], fn (int $number): DateTimeInterface => now()->toImmutable()->subMinutes($number));
}
