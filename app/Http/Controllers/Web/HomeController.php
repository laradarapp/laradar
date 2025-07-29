<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Environment;
use Carbon\Carbon;
use DB;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;

final class HomeController extends Controller
{
    #[Get('/', name: 'home')]
    public function index()
    {
        $currentMonthStart = Carbon::now()->startOfMonth();
        $currentMonthEnd = Carbon::now()->endOfMonth();
        $lastMonthStart = Carbon::now()->subMonth()->startOfMonth();
        $lastMonthEnd = Carbon::now()->subMonth()->endOfMonth();

        // Simple pagination query without joins
        $environments = Environment::query()
            ->orderBy('name')
            ->paginate(10);

        $environmentIds = $environments->pluck('id');
        $eventCounts = DB::table('daily_event_counts')
            ->whereIn('environment_id', $environmentIds)
            ->where(function ($query) use ($currentMonthStart, $currentMonthEnd, $lastMonthStart, $lastMonthEnd): void {
                $query->whereBetween('date', [$currentMonthStart, $currentMonthEnd])
                    ->orWhereBetween('date', [$lastMonthStart, $lastMonthEnd]);
            })
            ->select(
                'environment_id',
                DB::raw("SUM(CASE WHEN date BETWEEN '{$currentMonthStart->toDateString()}' AND '{$currentMonthEnd->toDateString()}' THEN count ELSE 0 END) as current_month_events"),
                DB::raw("SUM(CASE WHEN date BETWEEN '{$lastMonthStart->toDateString()}' AND '{$lastMonthEnd->toDateString()}' THEN count ELSE 0 END) as last_month_events")
            )
            ->groupBy('environment_id')
            ->get()
            ->keyBy('environment_id');

        $environments->through(function ($environment) use ($eventCounts) {
            $counts = $eventCounts->get($environment->id);
            $environment->current_month_events = $counts->current_month_events ?? 0;
            $environment->last_month_events = $counts->last_month_events ?? 0;

            return $environment;
        });

        return Inertia::render('Home/HomePage', ['environments' => $environments]);
    }
}
