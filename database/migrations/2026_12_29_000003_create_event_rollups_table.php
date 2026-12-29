<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * The hourly summary of every event type, filled only through materialized views. The labels have to be an
 * aggregate column too: ClickHouse refuses a plain one outside the sort key.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS event_rollups
            (
                environment_uuid UUID,
                source LowCardinality(String),
                group_hash FixedString(32),
                outcome LowCardinality(String),
                bucket DateTime('UTC'),
                labels SimpleAggregateFunction(any, Array(String)),
                events SimpleAggregateFunction(sum, UInt64),
                duration_sum SimpleAggregateFunction(sum, UInt64),
                duration_max SimpleAggregateFunction(max, UInt64),
                duration_quantiles AggregateFunction(quantilesTDigest(0.95, 0.99), UInt64),
                last_seen SimpleAggregateFunction(max, DateTime64(6, 'UTC'))
            )
            ENGINE = AggregatingMergeTree
            PARTITION BY toDate(bucket)
            ORDER BY (environment_uuid, source, group_hash, outcome, bucket)
            SETTINGS ttl_only_drop_parts = 1, non_replicated_deduplication_window = 1000,
                     fsync_after_insert = 1, fsync_part_directory = 1,
                     materialize_ttl_recalculate_only = 1
            SQL);
    }
};
