<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\JobChartsAction;
use App\Actions\Activities\Tables\JobGroupsTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/jobs')]
final class JobGroupController extends Controller
{
    #[Get('/', name: 'environment.jobs')]
    public function __invoke(
        string $environment,
        Request $request,
        JobGroupsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Jobs',
            'analyticsUrl' => route('environment.charts.jobs', ['environment' => $environment]),
            'namePlural' => 'jobs',
            'nameSingular' => 'job',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }
}
