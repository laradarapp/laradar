<?php

declare(strict_types=1);

namespace App\DTOs\Ingest;

final readonly class AcceptBatchDto
{
    /**
     * @param  resource  $body
     */
    public function __construct(
        public string $environmentUuid,
        public string $batchId,
        public string $contentHash,
        public mixed $body,
    ) {}
}
