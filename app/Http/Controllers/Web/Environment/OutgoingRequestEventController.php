<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\CacheEvents\GetPaginatedCacheDataAction;
use App\Actions\Activities\OutgoingEvents\GetPaginatedOutgoingDataAction;
use App\Actions\Analytics\Activities\CacheAnalyticsAction;
use App\Actions\Analytics\Activities\OutgoingRequestAnalyticsAction;
use App\Actions\Analytics\Activities\QueryAnalyticsAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/outgoing-requests')]
final class OutgoingRequestEventController extends Controller
{
    #[Get('/', name: 'environment.outgoing-requests')]
    public function index(
        string $environment,
        Request $request,
        GetPaginatedOutgoingDataAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Outgoing Requests',
            'analyticsUrl' => route('environment.outgoing-requests.analytics', ['environment' => $environment]),
            'objectPlural' => 'requests',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            )
        ]);
    }

    #[Get('/analytics/{identifier}', name: 'environment.outgoing-requests.analytics.identifier')]
    public function getSingleAnalytics(
        int                      $environmentId,
        string $identifier,
        OutgoingRequestAnalyticsAction    $action,
    ) {
        return $action->handle($identifier);
    }

    #[Get('/analytics', name: 'environment.outgoing-requests.analytics')]
    public function getFullAnalytics(
        int                      $environmentId,
        OutgoingRequestAnalyticsAction    $action,
    ) {
        return $action->handle();
    }

    #[Get('/{identifier}', name: 'environment.outgoing-requests')]
    public function show(int $environmentId, string $identifier) {
        return Inertia::render('Environment/OutgoingRequestEvent/Show', [
            'identifier' => $identifier,
        ]);
    }
}
