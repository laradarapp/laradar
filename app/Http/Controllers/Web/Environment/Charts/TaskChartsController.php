<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\TaskChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/tasks')]
final class TaskChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.tasks')]
    public function __invoke(
        TaskChartsAction $action,
    ): array {
        return $action->handle();
    }
}
