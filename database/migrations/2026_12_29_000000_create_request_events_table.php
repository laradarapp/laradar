<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * ClickHouse DDL is not transactional, so this is one idempotent statement. There is no down(), because
 * dropping an event table is never automatic.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS request_events
            (
                environment_uuid UUID,
                group_hash FixedString(32),
                timestamp DateTime64(6, 'UTC'),
                trace_id String,
                execution_id String,
                user String,
                duration UInt64,
                method LowCardinality(String),
                domain String,
                path String,
                status UInt16
            )
            ENGINE = MergeTree
            PARTITION BY toDate(timestamp)
            ORDER BY (environment_uuid, group_hash, timestamp)
            SETTINGS ttl_only_drop_parts = 1, non_replicated_deduplication_window = 1000,
                     fsync_after_insert = 1, fsync_part_directory = 1
            SQL);
    }
};
