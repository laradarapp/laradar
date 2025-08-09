<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\CacheChartsAction;
use App\Actions\Activities\Charts\ExceptionChartsAction;
use App\Actions\Activities\Charts\MailChartsAction;
use App\Actions\Activities\Tables\CacheKeysTableAction;
use App\Actions\Activities\Tables\ExceptionGroupsTableAction;
use App\Actions\Activities\Tables\LogsTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/exceptions')]
final class ExceptionEventController extends Controller
{
    #[Get('/', name: 'environment.exceptions')]
    public function index(
        string $environment,
        Request $request,
        ExceptionGroupsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Exceptions',
            'objectPlural' => 'exceptions',
            'analyticsUrl' => route('environment.exceptions.full-analytics', ['environment' => $environment]),
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

    #[Get('/analytics', name: 'environment.exceptions.full-analytics')]
    public function getFullAnalytics(
        ExceptionChartsAction $action,
    ): array {
        return $action->handle();
    }
}
