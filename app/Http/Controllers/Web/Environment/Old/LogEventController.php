<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Old;

use App\Actions\Activities\Tables\LogsTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/logs')]
final class LogEventController extends Controller
{
    #[Get('/', name: 'environment.logs')]
    public function index(
        string $environment,
        Request $request,
        LogsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Logs',
            'objectPlural' => 'logs',
            'hasCharts' => false,
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }
}
