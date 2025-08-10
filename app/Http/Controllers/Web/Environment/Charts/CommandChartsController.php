<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\CommandChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/commands')]
final class CommandChartsController extends Controller
{
    #[Get('/{identifier?}', name: 'environment.charts.commands')]
    public function __invoke(
        CommandChartsAction $action,
        string $environment,
        ?string $identifier = null,
    ): array {
        return $action->handle($identifier);
    }
}
