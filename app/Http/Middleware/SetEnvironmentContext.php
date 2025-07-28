<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Environment;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class SetEnvironmentContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $environment = null;

        if ($request->route('environment')) {
            $environment = Environment::where('id', $request->route('environment'))->firstOrFail();
        }

        Inertia::share('currentEnvironment', $environment);
        app()->instance('current.environment', $environment);

        return $next($request);
    }
}
