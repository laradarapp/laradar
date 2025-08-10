<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\QueryChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/queries')]
final class QueryChartsController extends Controller
{
    #[Get('/{identifier?}', name: 'environment.charts.queries')]
    public function __invoke(
        QueryChartsAction $action,
        string $environment,
        ?string $identifier = null,
    ): array {
        return $action->handle($identifier);
    }
}
