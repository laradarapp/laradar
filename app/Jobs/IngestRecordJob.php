<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Ingestion\StoreCacheEventAction;
use App\Actions\Ingestion\StoreCommandEventAction;
use App\Actions\Ingestion\StoreExceptionEventAction;
use App\Actions\Ingestion\StoreJobAttemptEventAction;
use App\Actions\Ingestion\StoreLogEventAction;
use App\Actions\Ingestion\StoreMailEventAction;
use App\Actions\Ingestion\StoreNotificationEventAction;
use App\Actions\Ingestion\StoreOutgoingRequestEventAction;
use App\Actions\Ingestion\StoreQueryEventAction;
use App\Actions\Ingestion\StoreQueuedJobEventAction;
use App\Actions\Ingestion\StoreRequestEventAction;
use App\Actions\Ingestion\StoreScheduledTaskEventAction;
use App\Actions\Ingestion\StoreUserEventAction;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Log;

final class IngestRecordJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly array $data,
        public readonly int $environmentId,
    ) {}

    public function handle(): void
    {
        $recordType = $this->data['t'];
        $actions = [
            'request' => StoreRequestEventAction::class,
            'query' => StoreQueryEventAction::class,
            'outgoing-request' => StoreOutgoingRequestEventAction::class,
            'exception' => StoreExceptionEventAction::class,
            'cache-event' => StoreCacheEventAction::class,
            'log' => StoreLogEventAction::class,
            'notification' => StoreNotificationEventAction::class,
            'mail' => StoreMailEventAction::class,
            'user' => StoreUserEventAction::class,
            'queued-job' => StoreQueuedJobEventAction::class,
            'job-attempt' => StoreJobAttemptEventAction::class,
            'command' => StoreCommandEventAction::class,
            'scheduled-task' => StoreScheduledTaskEventAction::class,
        ];

        try {
            $action = app($actions[$recordType]);
            $action->handle($this->environmentId, $this->data);
        } catch (Exception $e) {
            Log::error("Failed to process {$recordType} record", [
                'environment_id' => $this->environmentId,
                'record_type' => $recordType,
                'error' => $e->getMessage(),
                'data' => $this->data,
            ]);
        }
    }
}
