<?php

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\CacheChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/cache')]
class CacheChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.cache')]
    public function __invoke(
        CacheChartsAction $action,
    ) {
        return $action->handle();
    }
}
