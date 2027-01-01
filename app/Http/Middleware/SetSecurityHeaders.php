<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the headers that tell a browser what it may do with an answer, here and not in the web server, so that they are
 * also there behind a proxy. It is the outermost middleware, so an error page has them too. Files that the web server
 * sends itself never come here.
 */
final class SetSecurityHeaders
{
    private const int YEAR_IN_SECONDS = 31_536_000;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'");
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');

        // Only now, because whether a proxy may say so is known once the request was handled.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age='.self::YEAR_IN_SECONDS);
        }

        // Pages hold ingest tokens and events. Asking for the user would query the database, for ingest as well, so this only
        // looks whether the request has found one.
        if (Auth::hasUser()) {
            $response->headers->set('Cache-Control', 'no-store');
        }

        return $response;
    }
}
