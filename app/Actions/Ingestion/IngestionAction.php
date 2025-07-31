<?php

declare(strict_types=1);

namespace App\Actions\Ingestion;

use App\Actions\Analytics\UpdateEventAnalytics;
use App\Jobs\IngestRecordJob;
use App\Models\Environment;
use Log;

final readonly class IngestionAction
{
    public function __construct(
        private UpdateEventAnalytics $analyticsAction,
    ) {}

    public function handle(string $data, int $environmentId): void
    {
        $object = json_decode($data);
        if (! $object || ! is_object($object) || ! isset($object->records)) {
            Log::error('something went wrong');
            Log::info($object ? 'f' : 't');
            Log::info(is_object($object) ? 'f' : 't');
            Log::info(isset($object['records']) ? 'f' : 't');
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
