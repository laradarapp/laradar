<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Environment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds the environment by its ingest token. A database failure is deliberately not caught: answering 401
 * would send the operator after a token that is fine.
 */
final class AuthenticateIngestToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();

        $environment = $token === ''
            ? null
            : Environment::query()->where('token_hash', hash('sha256', $token))->first();

        abort_if($environment === null, 401, 'The ingest token is missing or unknown.');

        $request->attributes->set('environment', $environment);

        return $next($request);
    }
}
