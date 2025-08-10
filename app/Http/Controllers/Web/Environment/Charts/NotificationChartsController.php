<?php

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\CacheChartsAction;
use App\Actions\Activities\Charts\NotificationChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/notifications')]
class NotificationChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.notifications')]
    public function __invoke(
        NotificationChartsAction $action,
    ) {
        return $action->handle();
    }
}
