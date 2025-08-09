<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\CommandChartsAction;
use App\Actions\Activities\Charts\UserChartsAction;
use App\Actions\Activities\old\CommandRunsTableAction;
use App\Actions\Activities\Tables\UsersTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/users')]
final class UserEventController extends Controller
{
    #[Get('/', name: 'environment.users')]
    public function index(
        string $environment,
        Request $request,
        UsersTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Users',
            'analyticsUrl' => route('environment.users.full-analytics', ['environment' => $environment]),
            'objectPlural' => 'users',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                search: $request->get('search') ?? null,
                sortDir: $request->get('sortDir') ?? null,
            ),
        ]);
    }

    #[Get('/analytics', name: 'environment.users.full-analytics')]
    public function getFullAnalytics(
        UserChartsAction $action,
    ): array {
        return $action->handle();
    }
    //
    //    #[Get('/analytics/{identifier}', name: 'environment.commands.partial-analytics')]
    //    public function getPartialAnalytics(
    //        int                 $environmentId,
    //        string              $identifier,
    //        CommandChartsAction $action,
    //    ) {
    //        return $action->handle($identifier);
    //    }

    //    #[Get('/{identifier}', name: 'environment.commands.show-requests')]
    //    public function showRequests(
    //        Request $request,
    //        int $environment,
    //        string $identifier,
    //        CommandRunsTableAction $dataAction
    //    ) {
    //        $requests = $dataAction->handle(
    //            identifier: $identifier,
    //            filter: $request->get('filter') ?? null,
    //            sortBy: $request->get('sortBy') ?? null,
    //            sortDir: $request->get('sortDir') ?? null,
    //        );
    //
    //        return Inertia::render('Environment/CommandEvent/ShowRuns', [
    //            'commandRuns' => $requests,
    //            'identifier' => $identifier,
    //        ]);
    //    }
}
