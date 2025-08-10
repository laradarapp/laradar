<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\old\CommandRunsTableAction;
use App\Actions\Activities\Tables\CommandGroupsTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/commands')]
final class CommandEventController extends Controller
{
    #[Get('/', name: 'environment.commands')]
    public function __invoke(
        string $environment,
        Request $request,
        CommandGroupsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Commands',
            'analyticsUrl' => route('environment.charts.commands', ['environment' => $environment]),
            'namePlural' => 'commands',
            'nameSingular' => 'command',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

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
