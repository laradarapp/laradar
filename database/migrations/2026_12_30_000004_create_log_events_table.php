<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * One row for each log line. Lines have no group, so they are ordered by time alone. The duration is always 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS log_events
            (
                environment_uuid UUID,
                timestamp DateTime64(6, 'UTC'),
                trace_id String,
                execution_id String,
                user String,
                duration UInt64,
                level LowCardinality(String),
                message String,
                context String,
                execution_type LowCardinality(String),
                execution_name String
            )
            ENGINE = MergeTree
            PARTITION BY toDate(timestamp)
            ORDER BY (environment_uuid, timestamp)
            SETTINGS ttl_only_drop_parts = 1, non_replicated_deduplication_window = 1000,
                     fsync_after_insert = 1, fsync_part_directory = 1,
                     materialize_ttl_recalculate_only = 1
            SQL);
    }
};
