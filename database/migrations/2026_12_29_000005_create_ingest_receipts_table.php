<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * One row for each batch that is in ClickHouse. It recognises resent batches, and always keeps 90 days,
 * whatever the retention of events. A day is dropped once all of it is that old, hence 91.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS ingest_receipts
            (
                environment_uuid UUID,
                batch_id UUID,
                event_count UInt32,
                received_at DateTime64(3, 'UTC')
            )
            ENGINE = MergeTree
            PARTITION BY toDate(received_at)
            ORDER BY (environment_uuid, batch_id)
            TTL toDate(received_at) + toIntervalDay(91)
            SETTINGS ttl_only_drop_parts = 1, non_replicated_deduplication_window = 1000,
                     fsync_after_insert = 1, fsync_part_directory = 1,
                     materialize_ttl_recalculate_only = 1
            SQL);
    }
};
