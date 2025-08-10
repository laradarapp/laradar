<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\ExceptionChartsAction;
use App\Actions\Activities\Tables\ExceptionGroupsTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/exceptions')]
final class ExceptionGroupController extends Controller
{
    #[Get('/', name: 'environment.exceptions')]
    public function __invoke(
        string $environment,
        Request $request,
        ExceptionGroupsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Exceptions',
            'analyticsUrl' => route('environment.charts.exceptions', ['environment' => $environment]),
            'namePlural' => 'exceptions',
            'nameSingular' => 'exception',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }
}
