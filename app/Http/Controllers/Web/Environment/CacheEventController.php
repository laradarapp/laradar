<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\CacheEvents\GetPaginatedCacheDataAction;
use App\Actions\Analytics\Activities\CacheAnalyticsAction;
use App\Actions\Analytics\Activities\QueryAnalyticsAction;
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
        Request $request,
        GetPaginatedCacheDataAction $dataAction
    ) {
        $caches = $dataAction->handle(
            sortBy: $request->get('sortBy') ?? null,
            sortDir: $request->get('sortDir') ?? null,
        );

        return Inertia::render('Environment/CacheEvent/Index', [
            'caches' => $caches,
        ]);
    }

    #[Get('/analytics', name: 'environment.cache.analytics')]
    public function getFullAnalytics(
        int                      $environmentId,
        CacheAnalyticsAction    $action,
    ) {
        return $action->handle($environmentId);
    }
}
