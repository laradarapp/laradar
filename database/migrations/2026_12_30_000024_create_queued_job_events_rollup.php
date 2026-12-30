<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Summarises queued jobs by class, queue and hour, beside the attempts to run them. They have no duration.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE MATERIALIZED VIEW IF NOT EXISTS queued_job_events_rollup TO event_rollups AS
            SELECT
                environment_uuid,
                'job' AS source,
                group_hash,
                'queued' AS outcome,
                toStartOfHour(timestamp) AS bucket,
                any([class, toString(queue)]) AS labels,
                count() AS events,
                max(timestamp) AS last_seen
            FROM queued_job_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL);
    }
};
