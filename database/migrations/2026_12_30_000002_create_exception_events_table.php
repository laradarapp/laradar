<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * One row for each reported exception. It has no duration, so that column is always 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS exception_events
            (
                environment_uuid UUID,
                group_hash FixedString(32),
                timestamp DateTime64(6, 'UTC'),
                trace_id String,
                execution_id String,
                user String,
                duration UInt64,
                class String,
                message String,
                file String,
                line UInt32,
                handled UInt8
            )
            ENGINE = MergeTree
            PARTITION BY toDate(timestamp)
            ORDER BY (environment_uuid, group_hash, timestamp)
            SETTINGS ttl_only_drop_parts = 1, non_replicated_deduplication_window = 1000,
                     fsync_after_insert = 1, fsync_part_directory = 1,
                     materialize_ttl_recalculate_only = 1
            SQL);
    }
};
