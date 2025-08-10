<?php

namespace App\Http\Controllers\Web\Environment\Charts;

use App\Actions\Activities\Charts\CacheChartsAction;
use App\Actions\Activities\Charts\MailChartsAction;
use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/charts/mail')]
class MailChartsController extends Controller
{
    #[Get('/', name: 'environment.charts.mail')]
    public function __invoke(
        MailChartsAction $action,
    ) {
        return $action->handle();
    }
}
