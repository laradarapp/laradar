<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * One row for each attempt to run a job, whether on a queue or synchronously.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS job_attempt_events
            (
                environment_uuid UUID,
                group_hash FixedString(32),
                timestamp DateTime64(6, 'UTC'),
                trace_id String,
                execution_id String,
                user String,
                duration UInt64,
                job_id String,
                class String,
                queue LowCardinality(String),
                outcome LowCardinality(String)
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
