<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\JobChartsAction;
use App\Actions\Activities\Charts\QueryChartsAction;
use App\Actions\Activities\old\GetQueryDataAction;
use App\Actions\Activities\Tables\JobGroupsTableAction;
use App\Actions\Activities\Tables\QueryGroupsTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/jobs')]
final class JobEventController extends Controller
{
    #[Get('/', name: 'environment.jobs')]
    public function index(
        string $environment,
        Request $request,
        JobGroupsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Jobs',
            'analyticsUrl' => route('environment.jobs.full-analytics', ['environment' => $environment]),
            'objectPlural' => 'jobs',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

    #[Get('/analytics', name: 'environment.jobs.full-analytics')]
    public function getIdentAnalytics(
        int $environmentId,
        JobChartsAction $service,
    ): array {
        return $service->handle();
    }
}
