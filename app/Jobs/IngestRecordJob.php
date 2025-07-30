<?php

namespace App\Jobs;

use App\Actions\Ingestion\StoreCacheEventAction;
use App\Actions\Ingestion\StoreExceptionEventAction;
use App\Actions\Ingestion\StoreLogEventAction;
use App\Actions\Ingestion\StoreOutgoingRequestEventAction;
use App\Actions\Ingestion\StoreQueryEventAction;
use App\Actions\Ingestion\StoreRequestEventAction;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Log;

class IngestRecordJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly array $data,
        public readonly int $environmentId,
    ) {}

    public function handle(
        StoreRequestEventAction         $requestAction,
        StoreQueryEventAction           $queryAction,
        StoreOutgoingRequestEventAction $outgoingAction,
        StoreLogEventAction             $logAction,
        StoreCacheEventAction           $cacheAction,
        StoreExceptionEventAction       $exceptionAction,
    ): void {
        $recordType = $this->data['t'];
        $actions = [
            'request' => $requestAction,
            'query' => $queryAction,
            'outgoing-request' => $outgoingAction,
            'exception' => $exceptionAction,
            'cache' => $cacheAction,
            'log' => $logAction,
        ];

        try
        {
            $action = $actions[$recordType];
            $action->handle($this->environmentId, $this->data);
        }
        catch (Exception $e)
        {
            Log::error("Failed to process {$recordType} record", [
                'environment_id' => $this->environmentId,
                'record_type' => $recordType,
                'error' => $e->getMessage(),
                'data' => $this->data,
            ]);
        }
    }
}
