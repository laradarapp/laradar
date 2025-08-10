<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts\Dashboard;

use App\Actions\Activities\Charts\Dashboard\ActivityChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/dashboard/activity')]
final class ActivityChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.dashboard.activity')]
    public function __invoke(
        ActivityChartsAction $action,
        int $environmentId,
    ): array {
        return $action->handle();
    }
}
