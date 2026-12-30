<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use Illuminate\Support\Facades\Log;

final readonly class ApplyRetentionAction
{
    /**
     * The tables that hold events, with the column that dates them. Receipts are not among them: they always keep
     * 90 days, because resent batches are recognised by them.
     */
    private const array TABLES = [
        'request_events' => 'timestamp',
        'query_events' => 'timestamp',
        'outgoing_request_events' => 'timestamp',
        'exception_events' => 'timestamp',
        'cache_events' => 'timestamp',
        'log_events' => 'timestamp',
        'queued_job_events' => 'timestamp',
        'job_attempt_events' => 'timestamp',
        'command_events' => 'timestamp',
        'scheduled_task_events' => 'timestamp',
        'mail_events' => 'timestamp',
        'notification_events' => 'timestamp',
        'user_details' => 'timestamp',
        'event_rollups' => 'bucket',
    ];

    /**
     * @param  int  $days  the checked setting, from AppServiceProvider
     */
    public function __construct(private ClickHouse $clickHouse, private int $days) {}

    /**
     * Lowering the retention deletes the events beyond it for good. Raising it brings nothing back.
     *
     * @throws ClickHouseException possibly after some of the tables
     */
    public function __invoke(): void
    {
        foreach (self::TABLES as $table => $column) {
            if ($this->clickHouse->expireAfter($this->days, $table, $column)) {
                Log::info('Changed how long events are kept.', ['table' => $table, 'days' => $this->days]);
            }
        }
    }
}
