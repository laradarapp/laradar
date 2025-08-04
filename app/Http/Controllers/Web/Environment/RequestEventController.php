<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\CacheEvents\GetPaginatedCacheDataAction;
use App\Actions\Activities\RequestEvents\GetPaginatedRequestsAction;
use App\Actions\Activities\RequestEvents\GetPaginatedRoutesAction;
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
        GetPaginatedRoutesAction $dataAction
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

    #[Get('/analytics/{identifier}', name: 'environment.requests.partial-analytics')]
    public function getPartialAnalytics(
        int                      $environmentId,
        string $identifier,
        RequestAnalyticsAction    $action,
    ) {
        return $action->handle($environmentId, $identifier);
    }

    #[Get('/{identifier}', name: 'environment.requests.show-requests')]
    public function showRequests(
        Request $request,
        int $environment,
        string $identifier,
        GetPaginatedRequestsAction $dataAction
    ) {
        $requests = $dataAction->handle(
            identifier: $identifier,
            sortBy: $request->get('sortBy') ?? null,
            sortDir: $request->get('sortDir') ?? null,
            filter: $request->get('filter') ?? null,
        );

        return Inertia::render('Environment/RequestEvent/ShowRequests', [
            'requests' => $requests,
            'identifier' => $identifier,
        ]);
    }
}
