<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Environment;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Log;
use Symfony\Component\HttpFoundation\Response;

final class ApiTokenAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $authHeader = $request->header('Authorization');

        if (! $authHeader || mb_stripos($authHeader, 'bearer ') !== 0) {
            Log::warning('Missing or invalid Authorization header', ['header' => $authHeader]);
            throw new AuthenticationException('Unauthorized');
        }

        $token = mb_substr($authHeader, 7);
        if ($token === '' || $token === '0') {
            Log::warning('Empty token in Authorization header');
            throw new AuthenticationException('Unauthorized');
        }

        $environment = Environment::where('token', $token)->first();
        if (! $environment) {
            Log::warning('Environment not found for token', ['token' => mb_substr($token, 0, 8).'***']); // Log partial token for security
            throw new AuthenticationException('Unauthorized');
        }

        app()->instance('current.environment', $environment);

        return $next($request);
    }
}
