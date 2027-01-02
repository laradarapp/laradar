<?php

declare(strict_types=1);

use App\Actions\Ingest\FindMissingTablesAction;
use App\Models\AlertDelivery;
use App\Models\AlertMessage;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\Spool;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function (): void {
    // Runs the command and returns its exit code and its output with single spaces instead of dots.
    $this->status = function (): array {
        $code = Artisan::call('laradar:status');

        return [$code, preg_replace('/[ .]{2,}/', ' ', Artisan::output())];
    };
});

it('reports an empty spool and two databases that answer', function (): void {
    [$code, $output] = ($this->status)();

    expect($code)->toBe(0)->and($output)
        ->toContain('Waiting batches 0', 'Size 0 B', 'Oldest none', 'In quarantine 0', 'ClickHouse answers', 'PostgreSQL answers')
        ->not->toContain('--retry-quarantined')->not->toContain('Tables')->not->toContain('Disk');
});

it('reports a backlog and a quarantine without failing', function (): void {
    $this->freezeSecond();
    [$environmentUuid, $batchId] = $this->acceptBatch(str_repeat('x', 1536));
    touch($this->spoolPath("incoming/{$environmentUuid}_{$batchId}.gz"), (int) now()->timestamp - 750);
    $this->setAsideRecords([[1, 'x']]);
    File::ensureDirectoryExists($this->spoolPath('quarantine/'.Str::uuid7()));

    [$code, $output] = ($this->status)();

    expect($code)->toBe(0)->and($output)->toContain(
        'Waiting batches 1', 'Size 1.5 KB', 'Oldest 12 minutes', 'In quarantine 2', 'laradar:drain --retry-quarantined',
    );
});

it('says that the disk of the spool is almost full, and fails', function (): void {
    $this->freeBytes = Spool::RESERVE_BYTES - 1;

    [$code, $output] = ($this->status)();

    expect($code)->toBe(1)->and($output)
        ->toContain('Disk of the spool almost full', 'until 256 MB are free', '"Purging quarantine"', 'ClickHouse answers', 'PostgreSQL answers');
});

it('says that the free space cannot be read, and fails', function (): void {
    File::ensureDirectoryExists($this->spoolPath());
    $this->freeBytes = false;

    [$code, $output] = ($this->status)();

    expect($code)->toBe(1)->and($output)->toContain('Waiting batches 0', 'Disk of the spool its free space could not be read', 'ClickHouse answers');
});

it('fails when ClickHouse does not answer, and still reports the rest', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    [$code, $output] = ($this->status)();

    expect($code)->toBe(1)
        ->and($output)->toContain('Waiting batches 0', 'ClickHouse does not answer', 'PostgreSQL answers')
        ->not->toContain('Tables')->not->toContain('Restoring');
});

it('names what ClickHouse lacks, and fails', function (string $missing): void {
    $clickHouse = $this->incompleteClickHouse($missing);
    app()->instance(ClickHouse::class, $clickHouse);

    [$code, $output] = ($this->status)();

    expect($code)->toBe(1)
        ->and($output)->toContain('ClickHouse answers', 'in ClickHouse 1 missing', "\n {$missing}\n", 'migrate --force', '"Restoring"', 'PostgreSQL answers')
        // Nothing is repaired.
        ->and(app(FindMissingTablesAction::class)())->toBe([$missing])
        ->and(clickHouseTimeout($clickHouse))->toBe(120);
})->with('what ClickHouse may lack');

it('tells missing tables from missing views, which alone can leave events out of the figures', function (array $missing, array $said, array $unsaid): void {
    app()->instance(ClickHouse::class, $this->incompleteClickHouse(...$missing));

    [$code, $output] = ($this->status)();

    expect($code)->toBe(1)
        ->and($output)->toContain('Accepted events wait in the spool until these exist', ...$said);
    foreach ($unsaid as $text) {
        expect($output)->not->toContain($text);
    }
})->with([
    'only tables' => [
        ['query_events', 'ingest_receipts'],
        ["Tables in ClickHouse 2 missing \n query_events, ingest_receipts\n"],
        ['view', 'Views', 'figures'],
    ],
    'only views' => [
        ['mail_events_rollup', 'notification_events_rollup'],
        ["Views in ClickHouse 2 missing \n mail_events_rollup, notification_events_rollup\n", 'If a view was lost', 'are not in the figures'],
        ['Tables in'],
    ],
    'both' => [
        ['query_events', 'query_events_rollup'],
        ["Tables in ClickHouse 1 missing \n query_events\n", "Views in ClickHouse 1 missing \n query_events_rollup\n", 'If a view was lost'],
        [],
    ],
]);

it('fails when PostgreSQL does not answer, and still reports the rest', function (): void {
    $default = config('database.default');
    config([
        'database.connections.unreachable' => [...config("database.connections.{$default}"), 'port' => 1],
        'database.default' => 'unreachable',
    ]);

    try {
        [$code, $output] = ($this->status)();
    } finally {
        config(['database.default' => $default]);
    }

    expect($code)->toBe(1)
        ->and($output)->toContain('Waiting batches 0', 'ClickHouse answers', 'PostgreSQL does not answer');
});

it('fails when the spool cannot be read, and still reports the databases', function (): void {
    File::ensureDirectoryExists($this->spoolPath());
    chmod($this->spoolPath(), 0);

    try {
        [$code, $output] = ($this->status)();
    } finally {
        chmod($this->spoolPath(), 0770);
    }

    expect($code)->toBe(1)
        ->and($output)->toContain('The spool could not be read', 'ClickHouse answers', 'PostgreSQL answers');
});

it('says when alerts were last checked, and never fails for that', function (?int $minutesAgo, string $expected): void {
    $this->freezeSecond();
    DB::table('alert_notifier')->update(['completed_at' => $minutesAgo === null ? null : now()->subMinutes($minutesAgo)]);

    [$code, $output] = ($this->status)();

    expect($code)->toBe(0)->and($output)->toContain("Alerts last checked {$expected}")->not->toContain('OPERATOR')->not->toContain('not delivered');
})->with(['fresh' => [1, '1 minute ago'], 'old' => [1_500, '1 day ago'], 'never' => [null, 'never']]);

it('says so when the tables of alerts are missing', function (): void {
    Schema::drop('alert_notifier');

    [$code, $output] = ($this->status)();

    expect($code)->toBe(0)->and($output)->toContain('PostgreSQL answers', 'Alerts last checked could not be read');
});

it('says what keeps the operator from hearing of a problem', function (): void {
    $failed = fn (string $time) => AlertDelivery::factory()->for(AlertMessage::factory()->state(['environment_id' => null]), 'message')
        ->create(['user_id' => null, 'failed_at' => $time]);
    $failed('2027-01-01 10:00:00');
    $failed('2027-01-01 14:30:00');
    AlertDelivery::factory()->create(['failed_at' => '2027-01-02 09:00:00']);
    config(['laradar.operator_email' => 'ops@example.com']);

    [$code, $output] = ($this->status)();
    expect($code)->toBe(0)->and($output)->toContain('not delivered 1 January 2027, 14:30 UTC', 'but mail is off')->not->toContain('ops@');

    mailOn();
    expect(($this->status)()[1])->not->toContain('mail is off');

    config(['laradar.operator_email' => 'ops@@example']);
    expect(($this->status)()[1])->toContain('is not an email address')->not->toContain('ops@');
});
