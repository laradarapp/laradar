<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\QueryChartsAction;
use App\Actions\Activities\old\GetQueryDataAction;
use App\Actions\Activities\Tables\QueryGroupsTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/queries')]
final class QueryGroupController extends Controller
{
    #[Get('/', name: 'environment.queries')]
    public function __invoke(
        string $environment,
        Request $request,
        QueryGroupsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Queries',
            'analyticsUrl' => route('environment.charts.queries', ['environment' => $environment]),
            'namePlural' => 'queries',
            'nameSingular' => 'query',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

//    #[Get('/{identifier}', name: 'environment.queries.show')]
//    public function show(
//        string $environment,
//        string $identifier,
//        GetQueryDataAction $action
//    ) {
//        $data = $action->handle($identifier);
//
//        return Inertia::render('Environment/QueryEvent/Show', [
//            'queryInfo' => $data,
//        ]);
//    }
}
