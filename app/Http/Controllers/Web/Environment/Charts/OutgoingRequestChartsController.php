<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\OutgoingRequestChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/outgoing-requests')]
final class OutgoingRequestChartsController extends Controller
{
    #[Get('/{identifier?}', name: 'environment.charts.outgoing-requests')]
    public function __invoke(
        OutgoingRequestChartsAction $action,
        string $environment,
        ?string $identifier = null,
    ): array {
        return $action->handle($identifier);
    }
}
