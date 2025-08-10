<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\ExceptionChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/exceptions')]
final class ExceptionChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.exceptions')]
    public function __invoke(
        ExceptionChartsAction $action,
    ): array {
        return $action->handle();
    }
}
