<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\DTOs\Ingest\AcceptBatchDto;
use App\Services\Spool\BodyTooLargeException;
use App\Services\Spool\HashMismatchException;
use App\Services\Spool\InsufficientSpaceException;
use App\Services\Spool\Spool;

final readonly class AcceptBatchAction
{
    public function __construct(private Spool $spool) {}

    /**
     * Returns only once the batch is durably stored.
     *
     * @throws BodyTooLargeException
     * @throws HashMismatchException
     * @throws InsufficientSpaceException
     */
    public function __invoke(AcceptBatchDto $dto): void
    {
        $this->spool->accept($dto->environmentUuid, $dto->batchId, $dto->contentHash, $dto->body);
    }
}
