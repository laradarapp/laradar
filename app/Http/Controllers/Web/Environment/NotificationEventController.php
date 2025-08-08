<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\MailChartsAction;
use App\Actions\Activities\Charts\NotificationChartsAction;
use App\Actions\Activities\Charts\RequestChartsAction;
use App\Actions\Activities\old\GetPaginatedRequestsAction;
use App\Actions\Activities\Tables\MailGroupsTableAction;
use App\Actions\Activities\Tables\NotificationGroupsTableAction;
use App\Actions\Activities\Tables\RoutesTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/notifications')]
final class NotificationEventController extends Controller
{
    #[Get('/', name: 'environment.notifications')]
    public function index(
        string $environment,
        Request $request,
        NotificationGroupsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Notifications',
            'analyticsUrl' => route('environment.notifications.full-analytics', ['environment' => $environment]),
            'objectPlural' => 'notifications',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

    #[Get('/analytics', name: 'environment.notifications.full-analytics')]
    public function getFullAnalytics(
        NotificationChartsAction $action,
    ) {
        return $action->handle();
    }
}
