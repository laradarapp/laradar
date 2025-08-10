<?php

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\CacheChartsAction;
use App\Actions\Activities\Charts\JobChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/jobs')]
class JobChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.jobs')]
    public function __invoke(
        JobChartsAction $action,
    ) {
        return $action->handle();
    }
}
