<?php

declare(strict_types=1);

namespace App\Http\Requests\Ingest;

use App\DTOs\Ingest\AcceptBatchDto;
use App\Models\Environment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Validates the headers of an ingest request. It is not a FormRequest, because Laravel builds those by
 * reading the whole body into memory and decoding it as JSON. Here the body stays an unread stream.
 */
final readonly class IngestRequest
{
    public function __construct(private Request $request) {}

    public function toDto(): AcceptBatchDto
    {
        $batchId = Str::lower((string) $this->request->header('Laradar-Batch-Id'));
        $contentHash = Str::lower((string) $this->request->header('Laradar-Content-SHA256'));

        abort_unless(Str::isUuid($batchId, 7), 400, 'The Laradar-Batch-Id header must be a UUIDv7.');
        abort_unless(
            preg_match('/\A[0-9a-f]{64}\z/', $contentHash) === 1,
            400,
            'The Laradar-Content-SHA256 header must be a SHA-256 hash in hexadecimal.',
        );

        /** @var Environment $environment set by AuthenticateIngestToken, never taken from the payload */
        $environment = $this->request->attributes->get('environment');

        return new AcceptBatchDto(
            environmentUuid: $environment->uuid,
            batchId: $batchId,
            contentHash: $contentHash,
            body: $this->request->getContent(asResource: true),
        );
    }
}
