<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Changes the view in place. Dropping it first would leave a moment in which inserts are not summarised.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE request_events_rollup MODIFY QUERY
            SELECT
                environment_uuid,
                'request' AS source,
                group_hash,
                multiIf(
                    status BETWEEN 100 AND 199, '1xx',
                    status BETWEEN 200 AND 299, '2xx',
                    status BETWEEN 300 AND 399, '3xx',
                    status BETWEEN 400 AND 499, '4xx',
                    status BETWEEN 500 AND 599, '5xx',
                    'other'
                ) AS outcome,
                toStartOfHour(timestamp) AS bucket,
                any([toString(method), domain, path]) AS labels,
                count() AS events,
                sum(duration) AS duration_sum,
                max(duration) AS duration_max,
                quantilesTDigestState(0.95, 0.99)(duration) AS duration_quantiles,
                max(timestamp) AS last_seen,
                uniqStateIf(user, user != '') AS unique_users
            FROM request_events
            GROUP BY environment_uuid, source, group_hash, outcome, bucket
            SQL);
    }
};
