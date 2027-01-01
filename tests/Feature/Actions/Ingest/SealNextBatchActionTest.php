<?php

declare(strict_types=1);

use App\Actions\Ingest\SealNextBatchAction;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\Spool\Spool;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->storeReceipt = fn (string $environmentUuid, string $batchId) => app(ClickHouse::class)->insert(
        'ingest_receipts',
        [[
            'environment_uuid' => $environmentUuid,
            'batch_id' => $batchId,
            'event_count' => 1,
            'received_at' => now()->format('Y-m-d H:i:s.v'),
        ]],
        Str::uuid7().':ingest_receipts',
    );

    $this->sealedNames = fn (?string $sealed): array => $sealed === null
        ? []
        : array_map(basename(...), app(Spool::class)->sources($sealed));
});

it('deletes a resend and seals the others', function (): void {
    $first = $this->acceptBatch('a');
    $resent = $this->acceptBatch('b');
    $last = $this->acceptBatch('c');
    ($this->storeReceipt)(...$resent);

    $sealed = app(SealNextBatchAction::class)();

    expect(($this->sealedNames)($sealed))
        ->toEqualCanonicalizing([implode('_', $first).'.gz', implode('_', $last).'.gz'])
        ->and($this->spoolFiles('incoming'))->toBe([]);
});

it('looks past any number of resends', function (): void {
    foreach (range(1, 12) as $resend) {
        ($this->storeReceipt)(...$this->acceptBatch('a'));
    }

    $new = $this->acceptBatch('b');

    expect(($this->sealedNames)(app(SealNextBatchAction::class)()))->toBe([implode('_', $new).'.gz'])
        ->and($this->spoolFiles('incoming'))->toBe([]);
});

it('does not let environments hold up another, whatever ids they send', function (int $environments): void {
    $waiting = implode('_', $this->acceptBatch('a')).'.gz';
    touch($this->spoolPath("incoming/{$waiting}"), time() - 1);

    foreach (range(1, $environments) as $number) {
        $environmentUuid = (string) Str::uuid();

        foreach (range(1, 12) as $batch) {
            $this->acceptBatch('a', $environmentUuid, sprintf('00000000-%04x-7000-8000-%012x', $batch, $number));
        }
    }

    expect(($this->sealedNames)(app(SealNextBatchAction::class)()))->toHaveCount(5)->toContain($waiting);
})->with([1, 8]);

it('seals at most five batches, the oldest first', function (): void {
    $names = array_map(fn (): string => implode('_', $this->acceptBatch('a')).'.gz', range(1, 12));

    expect(($this->sealedNames)(app(SealNextBatchAction::class)()))->toEqualCanonicalizing(array_slice($names, 0, 5))
        ->and($this->spoolFiles('incoming'))->toEqualCanonicalizing(array_slice($names, 5));
});

it('returns nothing when nothing new is waiting', function (): void {
    expect(app(SealNextBatchAction::class)())->toBeNull();

    ($this->storeReceipt)(...$this->acceptBatch('a'));

    expect(app(SealNextBatchAction::class)())->toBeNull()
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('moves and deletes nothing when the receipts cannot be read', function (): void {
    ($this->storeReceipt)(...$this->acceptBatch('a'));
    $this->acceptBatch('b');
    $waiting = $this->spoolFiles('incoming');
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    expect(fn () => app(SealNextBatchAction::class)())->toThrow(ClickHouseException::class)
        ->and($this->spoolFiles('*'))->toBe($waiting)
        ->and($waiting)->toHaveCount(2);
});

it('does not take the receipt of another environment for its own', function (): void {
    $batchId = (string) Str::uuid7();
    ($this->storeReceipt)((string) Str::uuid(), $batchId);
    $own = $this->acceptBatch('a', batchId: $batchId);

    expect(($this->sealedNames)(app(SealNextBatchAction::class)()))->toBe([implode('_', $own).'.gz']);
});
