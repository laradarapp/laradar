<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Actions\Activities\QueryEvents\GetPaginatedQueryDataAction;
use App\Actions\Activities\QueryEvents\GetQueryDataAction;
use App\Actions\Analytics\Activities\QueryAnalyticsAction;
use App\Http\Controllers\Controller;
use App\Services\EventAnalyticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/queries')]
final class QueryEventController extends Controller
{
    #[Get('/', name: 'environment.queries')]
    public function index(
        string $environment,
        Request $request,
        GetPaginatedQueryDataAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Queries',
            'analyticsUrl' => route('environment.queries.full-analytics', ['environment' => $environment]),
            'objectPlural' => 'queries',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

    #[Get('/analytics/{identifier}', name: 'environment.queries.ident-analytics')]
    public function getIdentAnalytics(
        int                     $environmentId,
        string                  $identifier,
        QueryAnalyticsAction    $service,
    ) {
        return $service->handle($identifier);
    }

    #[Get('/analytics', name: 'environment.queries.full-analytics')]
    public function getFullAnalytics(
        int                      $environmentId,
        QueryAnalyticsAction    $service,
    ) {
        return $service->handle();
    }


    #[Get('/{identifier}', name: 'environment.queries.show')]
    public function show(
        string $environment,
        string $identifier,
        GetQueryDataAction $action
    ) {
        $data = $action->handle($identifier);

        return Inertia::render('Environment/QueryEvent/Show', [
            'queryInfo' => $data,
        ]);
    }
}
