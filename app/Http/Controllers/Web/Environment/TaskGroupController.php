<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\TaskChartsAction;
use App\Actions\Activities\Tables\TasksTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/tasks')]
final class TaskGroupController extends Controller
{
    #[Get('/', name: 'environment.tasks')]
    public function __invoke(
        string $environment,
        Request $request,
        TasksTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Tasks',
            'analyticsUrl' => route('environment.charts.tasks', ['environment' => $environment]),
            'namePlural' => 'tasks',
            'nameSingular' => 'task',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }
}
