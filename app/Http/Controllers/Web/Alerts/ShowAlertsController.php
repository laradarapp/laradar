<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Alerts;

use App\Actions\Alerts\FindLastCheckAction;
use App\Actions\Alerts\ListFindingsAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\AlertFindingResource;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

/**
 * Asks only PostgreSQL, so it opens while ClickHouse is away.
 */
#[Middleware('auth')]
#[Authorize('view', 'environment')]
final class ShowAlertsController extends Controller
{
    private const int LAST_PAGE = 1_000_000;

    #[Get('/environments/{environment}/alerts', name: 'alerts.index')]
    public function __invoke(
        Request $request,
        Environment $environment,
        ListFindingsAction $listFindings,
        FindLastCheckAction $findLastCheck,
    ): Response {
        // As everywhere, a page that cannot be used is the first.
        $page = filter_var($request->query('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::LAST_PAGE]]) ?: 1;
        $findings = $listFindings($environment, $page);
        $check = $findLastCheck();

        return Inertia::render('Alerts/Index', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            'checked' => ['at' => $check->at?->toJSON(), 'is_current' => $check->at !== null && ! $check->isOverdue],
            'query' => ['page' => $findings['page']],
            'table' => [
                'rows' => AlertFindingResource::collection($findings['rows']),
                'total' => $findings['total'],
                'page' => $findings['page'],
                'per_page' => ListFindingsAction::PER_PAGE,
            ],
        ]);
    }
}
