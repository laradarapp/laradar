<?php

namespace App\Jobs;

use App\Actions\Analytics\UpdateEventAnalytics;
use App\Actions\Ingestion\IngestionAction;
use App\Models\Environment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Storage;

class ProcessJsonJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $filePath,
        public int $environmentId
    ) {}

    public function handle(
        IngestionAction $action,
    ): void
    {
        $jsonData = gzdecode(Storage::disk('local')->get($this->filePath));
        $action->handle($jsonData, $this->environmentId);
        Storage::disk('local')->delete($this->filePath);
    }
}
