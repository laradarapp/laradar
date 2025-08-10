<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\JobChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/jobs')]
final class JobChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.jobs')]
    public function __invoke(
        JobChartsAction $action,
    ): array {
        return $action->handle();
    }
}
