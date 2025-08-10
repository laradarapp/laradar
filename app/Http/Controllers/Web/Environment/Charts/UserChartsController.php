<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\UserChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/users')]
final class UserChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.users')]
    public function __invoke(
        UserChartsAction $action,
    ): array {
        return $action->handle();
    }
}
