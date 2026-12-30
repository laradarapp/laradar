<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Summarises the requests of each signed-in user by the hour. These requests are in the summary by route as well, so a
 * sum over it must always name one source.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE MATERIALIZED VIEW IF NOT EXISTS request_events_user_rollup TO event_rollups AS
            SELECT
                environment_uuid,
                'user' AS source,
                lower(hex(MD5(user))) AS group_hash,
                'request' AS outcome,
                toStartOfHour(timestamp) AS bucket,
                any([user]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                max(timestamp) AS last_seen
            FROM request_events
            WHERE user != ''
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL);
    }
};
