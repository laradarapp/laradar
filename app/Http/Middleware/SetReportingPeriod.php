<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class SetReportingPeriod
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! session()->has('reporting_period')) {
            session(['reporting_period' => '24H']);
        }

        Inertia::share('auth.reportingPeriod', session('reporting_period'));

        return $next($request);
    }
}
