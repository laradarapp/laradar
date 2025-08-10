<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\NotificationChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/notifications')]
final class NotificationChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.notifications')]
    public function __invoke(
        NotificationChartsAction $action,
    ): array {
        return $action->handle();
    }
}
