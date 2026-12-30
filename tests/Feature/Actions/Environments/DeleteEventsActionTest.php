<?php

declare(strict_types=1);

use App\Actions\Environments\DeleteEventsAction;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->delete = fn (string ...$uuids) => app(DeleteEventsAction::class)($uuids);
    $this->logged = [];
    Log::listen(function ($message): void {
        $this->logged[] = [$message->message, ...$message->context];
    });
    // ClickHouse removes the rows when it gets to it.
    $this->waitUntil = function (Closure $condition): void {
        $giveUpAt = microtime(true) + 60;

        while (! $condition() && microtime(true) < $giveUpAt) {
            Sleep::for(200)->milliseconds();
        }
    };
    $this->nothing = ['rows' => [], 'summarised' => [], 'received' => 0, 'receipts' => 0];
});

it('does not wait until ClickHouse has removed the rows', function (): void {
    $environment = Environment::factory()->create();
    storeRecords($environment, [requestRecord()]);
    $count = fn (): int => $this->storedFigures([$environment->uuid])['rows'];
    app(ClickHouse::class)->statement('SYSTEM STOP MERGES request_events');

    try {
        $startedAt = microtime(true);
        app(ClickHouse::class)->deleteEnvironments('request_events', [$environment->uuid]);
        $seconds = microtime(true) - $startedAt;

        expect($seconds)->toBeLessThan(2)->and($count())->toBe(1);
    } finally {
        app(ClickHouse::class)->statement('SYSTEM START MERGES request_events');
    }

    ($this->waitUntil)(fn (): bool => $count() === 0);
    expect($count())->toBe(0);
});

it('removes everything of the given environments, and nothing of another', function (): void {
    [$first, $second, $other] = Environment::factory(3)->create();
    $types = [
        'request', 'query', 'outgoing_request', 'exception', 'cache_event', 'log', 'user', 'queued_job', 'job_attempt',
        'command', 'scheduled_task', 'mail', 'notification',
    ];

    foreach ([$first, $second, $other] as $environment) {
        storeRecords($environment, array_map(eventRecord(...), $types));
    }

    $stored = $this->everythingStored($other->uuid);
    expect($stored['rows'])->toHaveCount(count($types))
        ->and($stored['received'])->toBe(count($types))
        ->and($this->everythingStored($first->uuid))->toBe($stored);

    ($this->delete)($first->uuid, $second->uuid);

    foreach ([$first, $second] as $environment) {
        ($this->waitUntil)(fn (): bool => $this->everythingStored($environment->uuid) === $this->nothing);
        expect($this->everythingStored($environment->uuid))->toBe($this->nothing);
    }

    expect($this->everythingStored($other->uuid))->toBe($stored)->and($this->logged)->toBe([]);
});

it('covers every table that holds data of an environment', function (): void {
    $tables = array_column($this->clickHouseRows(<<<'SQL'
        SELECT DISTINCT table
        FROM system.columns
        WHERE database = currentDatabase() AND name = 'environment_uuid'
          AND table IN (SELECT name FROM system.tables WHERE database = currentDatabase() AND engine LIKE '%MergeTree')
        SQL), 'table');
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->delete)((string) Str::uuid());

    // With ClickHouse down, all of them are left.
    expect($this->logged)->toHaveCount(1)
        ->and($this->logged[0]['tables'])->toEqualCanonicalizing($tables);
});

it('gives up after one try when ClickHouse cannot be used, and says so once', function (Closure $port): void {
    config(['laradar.clickhouse.port' => $port()]);
    app()->forgetInstance(ClickHouse::class);
    $uuid = (string) Str::uuid();

    $startedAt = microtime(true);
    ($this->delete)($uuid);
    $seconds = microtime(true) - $startedAt;

    // A second try would take another three seconds.
    expect($seconds)->toBeLessThan(5)->and($this->logged)->toHaveCount(1);

    $line = json_encode($this->logged);

    expect($this->logged[0][0])->toBe('Events of a deleted environment are left to expire.')
        ->and($line)->not->toContain($uuid)
        ->and($line)->not->toContain('DELETE')
        ->and($line)->not->toContain('environment_uuid');
})->with([
    'refusing' => [fn (): int => 1],
    'silent' => [fn (): int => silentPort()],
]);

it('logs nothing that ClickHouse quotes in an error', function (): void {
    // ClickHouse repeats a value that it cannot read.
    $uuid = (string) Str::uuid();

    ($this->delete)("spoiled-{$uuid}");

    expect($this->logged)->toHaveCount(1)
        ->and($this->logged[0]['error'])->toMatch('/^Deletion from request_events failed with error \d+ \([A-Z_]+\)\.$/')
        ->and(json_encode($this->logged))->not->toContain('spoiled')->not->toContain($uuid)->not->toContain('DELETE');
});

it('stops after five seconds, and names the tables that are left', function (): void {
    $time = CarbonImmutable::now();
    // Every look at the clock takes two seconds: one at the start, and one before each table.
    Carbon::setTestNow(function () use (&$time): CarbonImmutable {
        return $time = $time->addSeconds(2);
    });

    ($this->delete)((string) Str::uuid());

    Carbon::setTestNow();

    expect($this->logged)->toHaveCount(1)
        ->and($this->logged[0]['error'])->toBe('It took longer than 5 seconds.')
        ->and($this->logged[0]['tables'][0])->toBe('outgoing_request_events')
        ->and($this->logged[0]['tables'])->toHaveCount(13);
});

it('sends nothing without an environment', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->delete)();

    expect($this->logged)->toBe([]);
});
