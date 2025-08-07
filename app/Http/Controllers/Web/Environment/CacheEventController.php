<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\CacheEvents\GetPaginatedCacheDataAction;
use App\Actions\Analytics\Activities\CacheAnalyticsAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/cache')]
final class CacheEventController extends Controller
{
    #[Get('/', name: 'environment.cache')]
    public function index(
        string $environment,
        Request $request,
        GetPaginatedCacheDataAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Cache',
            'analyticsUrl' => route('environment.cache.analytics', ['environment' => $environment]),
            'objectPlural' => 'keys',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

    #[Get('/analytics', name: 'environment.cache.analytics')]
    public function getFullAnalytics(
        CacheAnalyticsAction    $action,
    ) {
        return $action->handle();
    }
}
