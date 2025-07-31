<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Environment;
use Carbon\Carbon;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;

final class HomeController extends Controller
{
    #[Get('/', name: 'home')]
    public function index()
    {
        $currentMonthStart = Carbon::now()->startOfMonth();
        $currentMonthEnd = Carbon::now()->endOfMonth()->addDay();
        $lastMonthStart = Carbon::now()->subMonthNoOverflow()->startOfMonth();
        $lastMonthEnd = Carbon::now()->subMonthNoOverflow()->endOfMonth()->addDay();

        // Simple pagination query without joins
        $environments = Environment::query()
            ->withSum(['dailyEventCounts as current_month_events' => function ($query) use ($currentMonthStart, $currentMonthEnd): void {
                $query->whereBetween('date', [$currentMonthStart->toDateString(), $currentMonthEnd->toDateString()]);
            }], 'count')
            ->withSum(['dailyEventCounts as last_month_events' => function ($query) use ($lastMonthStart, $lastMonthEnd): void {
                $query->whereBetween('date', [$lastMonthStart->toDateString(), $lastMonthEnd->toDateString()]);
            }], 'count')
            ->get()
            ->map(function ($environment): \App\Models\Environment {
                $environment->current_month_events ??= 0;
                $environment->last_month_events ??= 0;

                return $environment;
            });

        return Inertia::render('Home/HomePage', ['environments' => $environments]);
    }
}
