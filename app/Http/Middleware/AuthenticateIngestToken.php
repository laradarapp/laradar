<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Environment;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds the environment by its ingest token. A database failure is answered with 503, never 401, which would
 * send the operator after a token that is fine.
 */
final class AuthenticateIngestToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();

        try {
            $environment = $token === ''
                ? null
                : Environment::query()->where('token_hash', hash('sha256', $token))->first();
        } catch (QueryException $exception) {
            // Its message holds the query with the hash of the token.
            Log::error('The ingest token could not be checked.', ['error' => $exception::class]);
            abort(503, 'Laradar cannot check the ingest token for now.');
        }

        abort_if($environment === null, 401, 'The ingest token is missing or unknown.');

        $request->attributes->set('environment', $environment);

        return $next($request);
    }
}
