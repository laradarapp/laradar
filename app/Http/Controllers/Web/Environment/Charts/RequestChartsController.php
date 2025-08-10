<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\RequestChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/requests')]
final class RequestChartsController extends Controller
{
    #[Get('/{identifier?}', name: 'environment.charts.requests')]
    public function __invoke(
        RequestChartsAction $action,
        int $environmentId,
        ?string $identifier = null,
    ): array {
        return $action->handle($identifier);
    }
}
