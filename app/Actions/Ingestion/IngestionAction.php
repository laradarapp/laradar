<?php

namespace App\Actions\Ingestion;

use App\Actions\Analytics\UpdateEventAnalytics;
use App\Jobs\IngestRecordJob;
use App\Models\Environment;
use Log;

class IngestionAction
{
    public function __construct(
        protected UpdateEventAnalytics $analyticsAction,
    ) {}

    public function handle(string $data, int $environmentId): void
    {
        $object = json_decode($data);
        if (!$object || !is_object($object) || !isset($object->records)) {
            Log::error("something went wrong");
            Log::info(!$object ? "t" : "f");
            Log::info(!is_object($object) ? "t" : "f");
            Log::info(!isset($object['records']) ? "t" : "f");
            Log::info($data);
            return;
        }

        $environment = Environment::find($environmentId);
        $this->analyticsAction->handle($environment, count($object->records));

        foreach ($object->records as $record) {
            dispatch(new IngestRecordJob(get_object_vars($record), $environmentId));
        }
    }
}
