<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Summarises cache operations by key, kind and hour.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE MATERIALIZED VIEW IF NOT EXISTS cache_events_rollup TO event_rollups AS
            SELECT
                environment_uuid,
                'cache_event' AS source,
                group_hash,
                event AS outcome,
                toStartOfHour(timestamp) AS bucket,
                any([key]) AS labels,
                count() AS events,
                max(timestamp) AS last_seen
            FROM cache_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL);
    }
};
