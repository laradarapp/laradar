<?php

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\CacheChartsAction;
use App\Actions\Activities\Charts\TaskChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/tasks')]
class TaskChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.tasks')]
    public function __invoke(
        TaskChartsAction $action,
    ) {
        return $action->handle();
    }
}
