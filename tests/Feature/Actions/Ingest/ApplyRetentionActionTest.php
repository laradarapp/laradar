<?php

declare(strict_types=1);

use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\DrainSealedBatchAction;
use App\Actions\Ingest\SealNextBatchAction;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    $this->keep = function (int $days): void {
        config(['laradar.retention_days' => $days]);
        app(ApplyRetentionAction::class)();
    };

    // ClickHouse drops expired parts in the background.
    $this->waitFor = function (array $expected, Closure $actual): void {
        $giveUpAt = microtime(true) + 60;

        while ($actual() !== $expected && microtime(true) < $giveUpAt) {
            usleep(100_000);
        }

        expect($actual())->toBe($expected);
    };
});

it('drops events beyond the retention, and moves the expiry of the others', function (string $table, string $source, Closure $record): void {
    try {
        ($this->keep)(90);
        // Each event lasts as long as it is old, so that it can be recognised.
        [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", array_map(
            fn (int $daysAgo): string => $record($daysAgo, $daysAgo),
            [0, 5, 20, 40, 80],
        ))));
        app(DrainSealedBatchAction::class)(app(SealNextBatchAction::class)());

        $kept = fn (): array => array_map(
            fn (string $sql): array => array_map(intval(...), array_column($this->clickHouseRows($sql), 'age')),
            [
                "SELECT duration AS age FROM {$table} WHERE environment_uuid = '{$environmentUuid}' ORDER BY age",
                "SELECT duration_sum AS age FROM event_rollups WHERE environment_uuid = '{$environmentUuid}' AND source = '{$source}' ORDER BY age",
            ],
        );
        // How many days after its own day a part expires, in both tables.
        $lifetimes = fn (): array => array_map(intval(...), array_column($this->clickHouseRows(<<<SQL
            SELECT DISTINCT dateDiff('day', toDate(partition, 'UTC'), toDate(delete_ttl_info_max, 'UTC')) AS days
            FROM system.parts
            WHERE database = currentDatabase() AND table IN ('{$table}', 'event_rollups') AND active AND rows > 0
              AND toDate(partition) BETWEEN today() - 5 AND today()
            SQL), 'days'));

        expect($kept())->toBe([[0, 5, 20, 40, 80], [0, 5, 20, 40, 80]]);

        ($this->keep)(30);
        ($this->waitFor)([[0, 5, 20], [0, 5, 20]], $kept);
        ($this->waitFor)([31], $lifetimes);

        ($this->keep)(10);
        ($this->waitFor)([[0, 5], [0, 5]], $kept);

        ($this->keep)(60);
        ($this->waitFor)([61], $lifetimes);

        expect($kept())->toBe([[0, 5], [0, 5]])
            ->and($this->storedFigures([$environmentUuid], $table, $source)['received'])->toBe(5);
    } finally {
        ($this->keep)(30);
    }
})->with('recorded events');

it('changes a table only when its retention differs, and never the receipts', function (): void {
    $definitions = fn (): array => array_column($this->clickHouseRows(<<<'SQL'
        SELECT name, extract(engine_full, 'TTL (.+) SETTINGS') AS ttl
        FROM system.tables
        WHERE database = currentDatabase() AND name IN ('request_events', 'event_rollups', 'ingest_receipts')
        SQL), 'ttl', 'name');

    ($this->keep)(30);
    $logged = [];
    Log::listen(function ($message) use (&$logged): void {
        $logged[] = $message->context;
    });

    try {
        ($this->keep)(30);

        expect($logged)->toBe([]);

        ($this->keep)(31);

        expect($logged)->toBe([['table' => 'request_events', 'days' => 31], ['table' => 'event_rollups', 'days' => 31]])
            ->and($definitions())->toEqualCanonicalizing([
                'request_events' => 'toDate(timestamp) + toIntervalDay(32)',
                'event_rollups' => 'toDate(bucket) + toIntervalDay(32)',
                'ingest_receipts' => 'toDate(received_at) + toIntervalDay(91)',
            ]);
    } finally {
        ($this->keep)(30);
    }
});
