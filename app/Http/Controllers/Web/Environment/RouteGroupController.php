<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\old\GetPaginatedRequestsAction;
use App\Actions\Activities\Tables\RoutesTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/requests')]
final class RouteGroupController extends Controller
{
    #[Get('/', name: 'environment.requests')]
    public function __invoke(
        string $environment,
        Request $request,
        RoutesTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Requests',
            'analyticsUrl' => route('environment.charts.requests', ['environment' => $environment]),
            'namePlural' => 'routes',
            'nameSingular' => 'route',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

    //    #[Get('/{identifier}', name: 'environment.requests.show-requests')]
    //    public function showRequests(
    //        Request $request,
    //        int $environment,
    //        string $identifier,
    //        GetPaginatedRequestsAction $dataAction
    //    ) {
    //        $requests = $dataAction->handle(
    //            identifier: $identifier,
    //            sortBy: $request->get('sortBy') ?? null,
    //            sortDir: $request->get('sortDir') ?? null,
    //            filter: $request->get('filter') ?? null,
    //        );
    //
    //        return Inertia::render('Environment/RequestEvent/ShowRequests', [
    //            'requests' => $requests,
    //            'identifier' => $identifier,
    //        ]);
    //    }
}
