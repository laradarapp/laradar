<?php

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\CacheChartsAction;
use App\Actions\Activities\Charts\UserChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/users')]
class UserChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.users')]
    public function __invoke(
        UserChartsAction $action,
    ) {
        return $action->handle();
    }
}
