<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Old;

use App\Actions\Activities\Charts\MailChartsAction;
use App\Actions\Activities\Tables\MailGroupsTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/mail')]
final class MailEventController extends Controller
{
    #[Get('/', name: 'environment.mail')]
    public function index(
        string $environment,
        Request $request,
        MailGroupsTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Mail',
            'analyticsUrl' => route('environment.mail.full-analytics', ['environment' => $environment]),
            'objectPlural' => 'mail',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                sortDir: $request->get('sortDir') ?? null,
                search: $request->get('search') ?? null,
            ),
        ]);
    }

    #[Get('/analytics', name: 'environment.mail.full-analytics')]
    public function getFullAnalytics(
        MailChartsAction $action,
    ): array {
        return $action->handle();
    }
}
