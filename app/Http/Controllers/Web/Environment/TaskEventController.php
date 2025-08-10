<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\JobChartsAction;
use App\Actions\Activities\Charts\QueryChartsAction;
use App\Actions\Activities\Charts\TaskChartsAction;
use App\Actions\Activities\old\GetQueryDataAction;
use App\Actions\Activities\Tables\JobGroupsTableAction;
use App\Actions\Activities\Tables\QueryGroupsTableAction;
use App\Actions\Activities\Tables\TasksTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/tasks')]
final class TaskEventController extends Controller
{
    #[Get('/', name: 'environment.tasks')]
    public function index(
        string $environment,
        Request $request,
        TasksTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Tasks',
            'analyticsUrl' => route('environment.tasks.full-analytics', ['environment' => $environment]),
            'objectPlural' => 'tasks',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

    #[Get('/analytics', name: 'environment.tasks.full-analytics')]
    public function getIdentAnalytics(
        int $environmentId,
        TaskChartsAction $service,
    ): array {
        return $service->handle();
    }
}
