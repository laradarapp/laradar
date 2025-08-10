<?php

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\RequestChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/requests')]
class RequestChartsController extends Controller
{
    #[Get('/{identifier?}', name: 'environment.charts.requests')]
    public function __invoke(
        RequestChartsAction $action,
        int $environmentId,
        string $identifier = null,
    ) {
        return $action->handle($identifier);
    }
}
