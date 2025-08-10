<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\CacheChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/cache')]
final class CacheChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.cache')]
    public function __invoke(
        CacheChartsAction $action,
    ): array {
        return $action->handle();
    }
}
