<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Switches the alerts of every environment off for one person, or of those of one team.
 */
final readonly class DeleteSubscriptionsAction
{
    public function __invoke(User $user, ?Team $team = null): void
    {
        DB::table('alert_subscriptions')
            ->where('user_id', $user->id)
            ->when($team !== null, fn ($subscriptions) => $subscriptions->whereIn('environment_id', $team->environments()->select('id')))
            ->delete();
    }
}
