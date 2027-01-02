<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Alerts;

use App\Actions\Alerts\UpdateRulesAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Alerts\UpdateAlertRulesRequest;
use App\Models\Environment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Put;

#[Middleware('auth')]
#[Authorize('update', 'environment')]
final class UpdateAlertRulesController extends Controller
{
    #[Put('/environments/{environment}/alerts', name: 'alerts.update')]
    public function __invoke(UpdateAlertRulesRequest $request, Environment $environment, UpdateRulesAction $updateRules): RedirectResponse
    {
        $updateRules($environment, $request->toDto());

        Inertia::flash('notice', 'What counts as a problem is saved.');

        return to_route('environments.settings', $environment);
    }
}
