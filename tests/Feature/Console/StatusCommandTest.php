<?php

declare(strict_types=1);

use App\Actions\Ingest\FindMissingTablesAction;
use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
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
        ->not->toContain('--retry-quarantined')->not->toContain('Tables');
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
        ->and($output)->toContain('ClickHouse answers', 'Tables in ClickHouse 1 missing', "\n {$missing}\n", 'migrate --force', '"Restoring"', 'are not in the figures', 'PostgreSQL answers')
        // Nothing is repaired.
        ->and(app(FindMissingTablesAction::class)())->toBe([$missing])
        ->and(clickHouseTimeout($clickHouse))->toBe(120);
})->with('what ClickHouse may lack');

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
