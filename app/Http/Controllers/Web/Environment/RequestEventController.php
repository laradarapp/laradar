<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\CacheEvents\GetPaginatedCacheDataAction;
use App\Actions\Activities\RequestEvents\GetPaginatedRequestDataAction;
use App\Actions\Analytics\Activities\CacheAnalyticsAction;
use App\Actions\Analytics\Activities\QueryAnalyticsAction;
use App\Actions\Analytics\Activities\RequestAnalyticsAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/requests')]
final class RequestEventController extends Controller
{
    #[Get('/', name: 'environment.requests')]
    public function index(
        Request $request,
        GetPaginatedRequestDataAction $dataAction
    ) {
        $requests = $dataAction->handle(
            sortBy: $request->get('sortBy') ?? null,
            sortDir: $request->get('sortDir') ?? null,
        );

        return Inertia::render('Environment/RequestEvent/Index', [
            'requests' => $requests,
        ]);
    }

    #[Get('/analytics', name: 'environment.requests.full-analytics')]
    public function getFullAnalytics(
        int                      $environmentId,
        RequestAnalyticsAction    $action,
    ) {
        return $action->handle($environmentId);
    }
}
