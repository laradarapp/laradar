<?php

declare(strict_types=1);

it('is partitioned by day, keeps 90 full days and every durability setting', function (): void {
    [$table] = $this->clickHouseRows(<<<'SQL'
        SELECT engine, partition_key, sorting_key, engine_full
        FROM system.tables
        WHERE database = currentDatabase() AND name = 'ingest_receipts'
        SQL);

    expect($table['engine'])->toBe('MergeTree')
        ->and($table['partition_key'])->toBe('toDate(received_at)')
        ->and($table['sorting_key'])->toBe('environment_uuid, batch_id')
        ->and($table['engine_full'])
        ->toContain('TTL toDate(received_at) + toIntervalDay(91)')
        ->toContain('ttl_only_drop_parts = 1')
        ->toContain('non_replicated_deduplication_window = 1000')
        ->toContain('fsync_after_insert = 1')
        ->toContain('fsync_part_directory = 1')
        ->toContain('materialize_ttl_recalculate_only = 1');
});
