<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateIngestToken;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Spatie\RouteAttributes\Attributes\Get;

/**
 * Lets the watcher check its address and token. Low disk space does not change the answer.
 */
#[Middleware(AuthenticateIngestToken::class)]
final class IngestProbeController extends Controller
{
    #[Get('/v1/ingest', name: 'ingest.probe')]
    public function __invoke(): Response
    {
        return response()->noContent();
    }
}
