<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\CacheEvents\GetPaginatedCacheDataAction;
use App\Actions\Activities\CommandEvents\GetPaginatedCommandDataAction;
use App\Actions\Activities\CommandEvents\GetPaginatedCommandRunsActions;
use App\Actions\Activities\RequestEvents\GetPaginatedRequestsAction;
use App\Actions\Activities\RequestEvents\GetPaginatedRoutesAction;
use App\Actions\Analytics\Activities\CacheAnalyticsAction;
use App\Actions\Analytics\Activities\CommandAnalyticsAction;
use App\Actions\Analytics\Activities\QueryAnalyticsAction;
use App\Actions\Analytics\Activities\RequestAnalyticsAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/commands')]
final class CommandEventController extends Controller
{
    #[Get('/', name: 'environment.commands')]
    public function index(
        string $environment,
        Request $request,
        GetPaginatedCommandDataAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Commands',
            'analyticsUrl' => route('environment.commands.full-analytics', ['environment' => $environment]),
            'objectPlural' => 'commands',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            )
        ]);
    }

    #[Get('/analytics', name: 'environment.commands.full-analytics')]
    public function getFullAnalytics(
        CommandAnalyticsAction    $action,
    ) {
        return $action->handle();
    }

    #[Get('/analytics/{identifier}', name: 'environment.commands.partial-analytics')]
    public function getPartialAnalytics(
        int                      $environmentId,
        string $identifier,
        CommandAnalyticsAction    $action,
    ) {
        return $action->handle($identifier);
    }

    #[Get('/{identifier}', name: 'environment.commands.show-requests')]
    public function showRequests(
        Request $request,
        int $environment,
        string $identifier,
        GetPaginatedCommandRunsActions $dataAction
    ) {
        $requests = $dataAction->handle(
            identifier: $identifier,
            filter: $request->get('filter') ?? null,
            sortBy: $request->get('sortBy') ?? null,
            sortDir: $request->get('sortDir') ?? null,
        );

        return Inertia::render('Environment/CommandEvent/ShowRuns', [
            'commandRuns' => $requests,
            'identifier' => $identifier,
        ]);
    }
}
