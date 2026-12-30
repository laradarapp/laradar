<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Summarises scheduled tasks by name, cron expression, outcome and hour. Runs without a duration have an outcome of their
 * own, so that averages and percentiles can leave them out. A skipped run never has one.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE MATERIALIZED VIEW IF NOT EXISTS scheduled_task_events_rollup TO event_rollups AS
            SELECT
                environment_uuid,
                'scheduled_task' AS source,
                group_hash,
                if(e.outcome = 'skipped' OR e.is_timed = 1, toString(e.outcome), concat(e.outcome, '_untimed')) AS outcome,
                toStartOfHour(timestamp) AS bucket,
                any([name, expression]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen
            FROM scheduled_task_events AS e
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL);
    }
};
