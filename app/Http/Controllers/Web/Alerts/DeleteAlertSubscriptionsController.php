<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Alerts;

use App\Actions\Alerts\DeleteSubscriptionsAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Delete;

/**
 * Everything that one person has switched on, in all of their teams.
 */
#[Middleware('auth')]
final class DeleteAlertSubscriptionsController extends Controller
{
    #[Delete('/profile/alert-subscriptions', name: 'alert-subscriptions.destroy')]
    public function __invoke(#[CurrentUser] User $user, DeleteSubscriptionsAction $deleteSubscriptions): RedirectResponse
    {
        $deleteSubscriptions($user);

        Inertia::flash('notice', 'All your alerts are switched off.');

        return to_route('profile.show');
    }
}
