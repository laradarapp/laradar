<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\DTOs\Events\RequestEventDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\BatchReader;
use App\Services\Spool\Spool;
use Generator;

final readonly class DrainSealedBatchAction
{
    public function __construct(
        private Spool $spool,
        private BatchReader $reader,
        private ClickHouse $clickHouse,
    ) {}

    /**
     * Stores every record of one sealed directory, then deletes it. After any failure the directory is
     * unchanged, so a retry sends the same rows under the same token.
     */
    public function __invoke(string $sealed): void
    {
        $this->clickHouse->insert('request_events', $this->rows($sealed), basename($sealed).':request_events');

        $this->spool->markStored($sealed, 'request_events');
        $this->spool->markStored($sealed, 'ingest_receipts');
        $this->spool->finish($sealed);
    }

    /**
     * Yields the rows one at a time, so memory does not grow with the batch.
     *
     * @return Generator<int, array<string, int|string>>
     */
    private function rows(string $sealed): Generator
    {
        foreach ($this->spool->sources($sealed) as $file) {
            // Named <environment uuid>_<batch id>.gz by the ingest endpoint.
            $environmentUuid = strstr(basename($file), '_', before_needle: true);

            foreach ($this->reader->records($file) as $record) {
                yield RequestEventDto::fromRecord($environmentUuid, $record)->toRow();
            }
        }
    }
}
