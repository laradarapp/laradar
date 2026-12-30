<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Summarises log lines by class of level and hour. They have no group, so all share one hash and have no labels. The
 * levels are stored as given, and an unknown one counts as information.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE MATERIALIZED VIEW IF NOT EXISTS log_events_rollup TO event_rollups AS
            SELECT
                environment_uuid,
                'log' AS source,
                repeat('0', 32) AS group_hash,
                multiIf(
                    lower(level) IN ('emergency', 'alert', 'critical', 'error'), 'error',
                    lower(level) = 'warning', 'warning',
                    'info'
                ) AS outcome,
                toStartOfHour(timestamp) AS bucket,
                count() AS events,
                max(timestamp) AS last_seen
            FROM log_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL);
    }
};
