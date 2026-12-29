<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Ingest\AcceptBatchAction;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateIngestToken;
use App\Http\Requests\Ingest\IngestRequest;
use App\Services\Spool\BodyTooLargeException;
use App\Services\Spool\HashMismatchException;
use App\Services\Spool\InsufficientSpaceException;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware(AuthenticateIngestToken::class)]
final class IngestController extends Controller
{
    /**
     * The watcher deletes its only copy on exactly 202, so nothing but the last line may answer that.
     */
    #[Post('/v1/ingest', name: 'ingest')]
    public function __invoke(IngestRequest $request, AcceptBatchAction $acceptBatch): Response
    {
        try {
            $acceptBatch($request->toDto());
        } catch (InsufficientSpaceException) {
            abort(503, 'Laradar is low on disk space.');
        } catch (BodyTooLargeException) {
            abort(413, 'The body is over 9 MB.');
        } catch (HashMismatchException) {
            abort(422, 'The body does not match the Laradar-Content-SHA256 header.');
        }

        return response()->noContent(202);
    }
}
