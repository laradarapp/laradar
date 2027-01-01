<?php

declare(strict_types=1);

/** One of each kind: ClickHouse refuses rows for a missing table, and says nothing about a missing view. */
dataset('what ClickHouse may lack', [
    'a table of events' => ['query_events'],
    'the receipts' => ['ingest_receipts'],
    'a view' => ['mail_events_rollup'],
]);
