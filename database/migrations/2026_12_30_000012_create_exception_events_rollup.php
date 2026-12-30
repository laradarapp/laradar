<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Summarises exceptions by class and location, state and hour, with the newest message of each group.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE MATERIALIZED VIEW IF NOT EXISTS exception_events_rollup TO event_rollups AS
            SELECT
                environment_uuid,
                'exception' AS source,
                group_hash,
                if(handled = 1, 'handled', 'unhandled') AS outcome,
                toStartOfHour(timestamp) AS bucket,
                any([class, concat(file, ':', toString(line))]) AS labels,
                count() AS events,
                max(timestamp) AS last_seen,
                uniqStateIf(user, user != '') AS unique_users,
                max((timestamp, message)) AS latest_message
            FROM exception_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL);
    }
};
