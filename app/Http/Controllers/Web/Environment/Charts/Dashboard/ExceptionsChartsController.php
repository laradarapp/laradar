<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts\Dashboard;

use App\Actions\Activities\Charts\Dashboard\ActivityChartsAction;
use App\Actions\Activities\Charts\Dashboard\ExceptionsChartsAction;
use App\Actions\Activities\Charts\Dashboard\JobsChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/dashboard/exceptions')]
final class ExceptionsChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.dashboard.exceptions')]
    public function __invoke(
        ExceptionsChartsAction $action,
    ): array {
        return $action->handle();
    }
}
