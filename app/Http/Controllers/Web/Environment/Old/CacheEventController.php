<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Old;

use App\Actions\Activities\Charts\CacheChartsAction;
use App\Actions\Activities\Tables\CacheKeysTableAction;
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
        CacheKeysTableAction $dataAction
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
        CacheChartsAction $action,
    ): array {
        return $action->handle();
    }
}
