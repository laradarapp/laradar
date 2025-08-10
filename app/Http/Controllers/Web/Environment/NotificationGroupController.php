<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\NotificationChartsAction;
use App\Actions\Activities\Tables\NotificationGroupsTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/notifications')]
final class NotificationGroupController extends Controller
{
    #[Get('/', name: 'environment.notifications')]
    public function __invoke(
        string $environment,
        Request $request,
        NotificationGroupsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Notifications',
            'analyticsUrl' => route('environment.charts.notifications', ['environment' => $environment]),
            'namePlural' => 'notifications',
            'nameSingular' => 'notification',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }
}
