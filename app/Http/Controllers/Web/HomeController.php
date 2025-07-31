<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DailyEventCount;
use App\Models\Environment;
use Carbon\Carbon;
use DB;
use Illuminate\Http\Request;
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
        $environments = Environment::withSum(['dailyEventCounts as current_month_events' => function ($query) use ($currentMonthStart, $currentMonthEnd): void {
            $query->whereBetween('date', [$currentMonthStart->toDateString(), $currentMonthEnd->toDateString()]);
        }], 'count')
            ->withSum(['dailyEventCounts as last_month_events' => function ($query) use ($lastMonthStart, $lastMonthEnd): void {
                $query->whereBetween('date', [$lastMonthStart->toDateString(), $lastMonthEnd->toDateString()]);
            }], 'count')
            ->paginate(10)
            ->through(function ($environment) {
                $environment->current_month_events ??= 0;
                $environment->last_month_events ??= 0;

                return $environment;
            });

        return Inertia::render('Home/HomePage', ['environments' => $environments]);
    }

    #[Get('/data/environment/events')]
    public function environmentEvents(Request $request)
    {
        $days = $request->get('days', 60);
        $endDate = Carbon::today();
        $startDate = $endDate->copy()->subDays($days - 1);

        // Get aggregated counts grouped by date
        $data = DailyEventCount::select(
            DB::raw('date'),
            DB::raw('SUM(count) as total_count')
        )
            ->whereBetween('date', [$startDate->toDateString(), $endDate->copy()->addDay()->toDateString()])
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(function ($item) {
                $item->date = mb_substr((string) $item->date, 0, 10);

                return $item;
            })
            ->keyBy('date');

        // Generate all dates in range with zeros for missing dates
        $dates = [];
        $counts = [];

        for ($date = $startDate->copy(); $date <= $endDate; $date->addDay()) {
            $dateString = $date->format('Y-m-d');
            $dates[] = $dateString;
            $counts[] = $data->has($dateString) ? (int) $data->get($dateString)->total_count : 0;
        }

        return response()->json([
            'dates' => $dates,
            'counts' => $counts,
            'series' => [
                [
                    'name' => 'Events',
                    'type' => 'line',
                    'smooth' => true,
                    'areaStyle' => [],
                    'data' => $counts,
                ],
            ],
        ]);
    }
}
