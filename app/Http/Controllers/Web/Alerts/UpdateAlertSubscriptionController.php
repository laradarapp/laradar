<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Alerts;

use App\Actions\Alerts\UpdateSubscriptionAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Alerts\UpdateAlertSubscriptionRequest;
use App\Models\Environment;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Put;

/**
 * For oneself only.
 */
#[Middleware('auth')]
#[Authorize('view', 'environment')]
final class UpdateAlertSubscriptionController extends Controller
{
    #[Put('/environments/{environment}/alert-subscription', name: 'alert-subscription.update')]
    public function __invoke(
        UpdateAlertSubscriptionRequest $request,
        Environment $environment,
        #[CurrentUser] User $user,
        UpdateSubscriptionAction $updateSubscription,
    ): RedirectResponse {
        $updateSubscription($environment, $user, $request->isOn());

        Inertia::flash('notice', $request->isOn() ? 'You will get the alerts of this environment.' : 'You get no more alerts of this environment.');

        return to_route('environments.settings', $environment);
    }
}
