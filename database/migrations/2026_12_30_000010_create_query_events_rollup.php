<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Summarises queries by statement and connection, and hour.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE MATERIALIZED VIEW IF NOT EXISTS query_events_rollup TO event_rollups AS
            SELECT
                environment_uuid,
                'query' AS source,
                group_hash,
                '' AS outcome,
                toStartOfHour(timestamp) AS bucket,
                any([sql, toString(connection)]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen
            FROM query_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL);
    }
};
