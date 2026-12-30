<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;

final readonly class RequireSummaryViewsAction
{
    /** Every view that fills event_rollups. */
    private const array VIEWS = [
        'request_events_rollup',
        'request_events_user_rollup',
        'query_events_rollup',
        'outgoing_request_events_rollup',
        'exception_events_rollup',
        'exception_events_user_rollup',
        'cache_events_rollup',
        'log_events_rollup',
    ];

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * A new drainer may start before the migrations of its release have finished. ClickHouse refuses rows for a
     * missing table, but says nothing about a missing view: the events would be stored and never counted.
     *
     * @throws ClickHouseException when a view is missing, as for a missing table
     */
    public function __invoke(): void
    {
        $this->clickHouse->requireTables(self::VIEWS);
    }
}
