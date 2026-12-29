<?php

declare(strict_types=1);

use App\Actions\Ingest\DrainSealedBatchAction;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\Spool\Spool;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seal = fn (): string => app(Spool::class)->seal(app(Spool::class)->waiting());

    $this->drain = fn (string $sealed) => app(DrainSealedBatchAction::class)($sealed);

    $this->receipts = fn (string ...$environmentUuids): array => $this->clickHouseRows(
        "SELECT environment_uuid, batch_id, event_count, toUnixTimestamp64Milli(received_at) AS received_at
        FROM ingest_receipts WHERE environment_uuid IN ('".implode("', '", $environmentUuids)."') ORDER BY toString(batch_id)",
    );
});

it('stores a receipt for every batch, once', function (): void {
    $first = $this->acceptBatch(gzencode(requestRecord()."\n".requestRecord()));
    $second = $this->acceptBatch(gzencode(requestRecord()));
    $empty = $this->acceptBatch(gzencode("\n"), $first[0]);
    $sealed = ($this->seal)();
    File::copyDirectory($sealed, $this->spoolPath('copy'));
    // The receipts must not depend on when the batch is drained.
    $this->travel(2)->hours();

    ($this->drain)($sealed);

    $sealedAt = hexdec(substr(str_replace('-', '', basename($sealed)), 0, 12));
    $receipts = [
        ['environment_uuid' => $first[0], 'batch_id' => $first[1], 'event_count' => 2, 'received_at' => $sealedAt],
        ['environment_uuid' => $second[0], 'batch_id' => $second[1], 'event_count' => 1, 'received_at' => $sealedAt],
        ['environment_uuid' => $empty[0], 'batch_id' => $empty[1], 'event_count' => 0, 'received_at' => $sealedAt],
    ];

    expect(($this->receipts)($first[0], $second[0]))->toBe($receipts)
        ->and($this->spoolFiles('sealed'))->toBe([]);

    // As after a crash before the first marker.
    rename($this->spoolPath('copy'), $sealed);
    $this->travel(2)->hours();
    ($this->drain)($sealed);

    expect(($this->receipts)($first[0], $second[0]))->toBe($receipts)
        ->and($this->storedFigures([$first[0], $second[0]]))
        ->toMatchArray(['rows' => 3, 'summarised_rows' => 3, 'received' => 3, 'receipts' => 3]);
});

it('removes an empty sealed directory without asking ClickHouse', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);
    app(Spool::class)->nextSealed();
    mkdir($sealed = $this->spoolPath('sealed/'.Str::uuid7()));

    ($this->drain)($sealed);

    expect($this->spoolFiles('*'))->toBe([]);
});

it('only deletes what is left once the receipts are stored', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord()));
    $sealed = ($this->seal)();
    app(Spool::class)->markStored($sealed, 'ingest_receipts');

    ($this->drain)($sealed);

    expect($this->storedFigures([$environmentUuid])['rows'])->toBe(0)
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('keeps a batch whose receipts cannot be stored, and stores it once afterwards', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])."\n".requestRecord(['duration' => 5])));
    $sealed = ($this->seal)();
    $clickHouse = app(ClickHouse::class);
    $clickHouse->statement('RENAME TABLE ingest_receipts TO ingest_receipts_away');

    try {
        expect(fn () => ($this->drain)($sealed))->toThrow(ClickHouseException::class, 'UNKNOWN_TABLE');
    } finally {
        $clickHouse->statement('RENAME TABLE ingest_receipts_away TO ingest_receipts');
    }

    expect($this->spoolFiles('sealed'))->toBe([basename($sealed)])
        ->and($this->spoolFiles('sealed/*'))->toHaveCount(2)->toContain('request_events.stored')
        ->and($this->spoolFiles('quarantine'))->toBe([]);

    ($this->drain)($sealed);

    expect($this->storedFigures([$environmentUuid]))->toBe([
        'rows' => 2, 'duration' => 12, 'summarised_rows' => 2, 'summarised_duration' => 12, 'received' => 2, 'receipts' => 1,
    ])->and($this->spoolFiles('*'))->toBe([]);
});
