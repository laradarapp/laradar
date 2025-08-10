<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts\Dashboard;

use App\Actions\Activities\Charts\Dashboard\ActivityChartsAction;
use App\Actions\Activities\Charts\Dashboard\JobsChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/dashboard/jobs')]
final class JobsChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.dashboard.jobs')]
    public function __invoke(
        JobsChartsAction $action,
    ): array {
        return $action->handle();
    }
}
