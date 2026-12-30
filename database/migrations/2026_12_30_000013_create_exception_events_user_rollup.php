<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Summarises the exceptions of each signed-in user by the hour, beside their requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE MATERIALIZED VIEW IF NOT EXISTS exception_events_user_rollup TO event_rollups AS
            SELECT
                environment_uuid,
                'user' AS source,
                lower(hex(MD5(user))) AS group_hash,
                'exception' AS outcome,
                toStartOfHour(timestamp) AS bucket,
                any([user]) AS labels,
                count() AS events,
                max(timestamp) AS last_seen
            FROM exception_events
            WHERE user != ''
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL);
    }
};
