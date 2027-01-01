<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;

final readonly class FindMissingTablesAction
{
    /** Every view that fills event_rollups. A new one goes into SOURCES too. */
    public const array VIEWS = [
        'request_events_rollup',
        'request_events_user_rollup',
        'query_events_rollup',
        'outgoing_request_events_rollup',
        'exception_events_rollup',
        'exception_events_user_rollup',
        'cache_events_rollup',
        'log_events_rollup',
        'queued_job_events_rollup',
        'job_attempt_events_rollup',
        'command_events_rollup',
        'scheduled_task_events_rollup',
        'mail_events_rollup',
        'notification_events_rollup',
    ];

    /**
     * The table that each view reads, and the source under which event_rollups holds what it makes of it.
     *
     * The SELECT of a view must never use a function that can throw on a row that its table accepted. The drainer runs it
     * again over stored events, and when that fails every time, the batch and everything behind it wait.
     */
    public const array SOURCES = [
        'request_events_rollup' => ['request_events', 'request'],
        'request_events_user_rollup' => ['request_events', 'user'],
        'query_events_rollup' => ['query_events', 'query'],
        'outgoing_request_events_rollup' => ['outgoing_request_events', 'outgoing_request'],
        'exception_events_rollup' => ['exception_events', 'exception'],
        'exception_events_user_rollup' => ['exception_events', 'user'],
        'cache_events_rollup' => ['cache_events', 'cache_event'],
        'log_events_rollup' => ['log_events', 'log'],
        'queued_job_events_rollup' => ['queued_job_events', 'job'],
        'job_attempt_events_rollup' => ['job_attempt_events', 'job'],
        'command_events_rollup' => ['command_events', 'command'],
        'scheduled_task_events_rollup' => ['scheduled_task_events', 'scheduled_task'],
        'mail_events_rollup' => ['mail_events', 'mail'],
        'notification_events_rollup' => ['notification_events', 'notification'],
    ];

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * What ClickHouse lacks of the tables and views that the migrations create: some until the migrations of a new release
     * have finished, all after PostgreSQL was restored beside an empty ClickHouse. ClickHouse refuses rows for a missing
     * table, but says nothing about a missing view: the events would be stored and never counted.
     *
     * @param  int  $seconds  to wait for the answer, which a busy ClickHouse may give late. A page cannot wait as long
     * @return list<string>
     *
     * @throws ClickHouseException when ClickHouse cannot be asked
     */
    public function __invoke(int $seconds = ClickHouse::PIPELINE_SECONDS): array
    {
        return $this->clickHouse->missingTables([
            ...array_keys(ApplyRetentionAction::TABLES),
            'ingest_receipts',
            ...self::VIEWS,
        ], $seconds);
    }
}
