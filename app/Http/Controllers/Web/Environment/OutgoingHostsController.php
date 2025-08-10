<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\OutgoingRequestChartsAction;
use App\Actions\Activities\Tables\OutgoingHostsTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/outgoing-requests')]
final class OutgoingHostsController extends Controller
{
    #[Get('/', name: 'environment.outgoing-requests')]
    public function __invoke(
        string $environment,
        Request $request,
        OutgoingHostsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Outgoing Requests',
            'analyticsUrl' => route('environment.charts.outgoing-requests', ['environment' => $environment]),
            'namePlural' => 'hosts',
            'nameSingular' => 'host',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

//    #[Get('/{identifier}', name: 'environment.outgoing-requests')]
//    public function show(int $environmentId, string $identifier)
//    {
//        return Inertia::render('Environment/OutgoingRequestEvent/Show', [
//            'identifier' => $identifier,
//        ]);
//    }
}
