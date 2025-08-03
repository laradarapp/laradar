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

#[Prefix('/environment/{environment:id}/')]
final class QueryEventController extends Controller
{
    #[Get('queries', name: 'environment.queries')]
    public function index(
        Request $request,
        GetPaginatedQueryDataAction $dataAction
    ) {

        $queries = $dataAction->handle(
            sortBy: $request->get('sortBy') ?? null,
            sortDir: $request->get('sortDir') ?? null,
        );

        return Inertia::render('Environment/QueryEvent/Index', [
            'queries' => $queries,
        ]);
    }

    #[Get('queries/analytics/{identifier}', name: 'environment.queries.ident-analytics')]
    public function getIdentAnalytics(
        int                     $environmentId,
        string                  $identifier,
        QueryAnalyticsAction    $service,
    ) {
        return $service->handle($environmentId, $identifier);
    }

    #[Get('queries/analytics', name: 'environment.queries.full-analytics')]
    public function getFullAnalytics(
        int                      $environmentId,
        QueryAnalyticsAction    $service,
    ) {
        return $service->handle($environmentId);
    }


    #[Get('queries/{identifier}', name: 'environment.queries.show')]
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
