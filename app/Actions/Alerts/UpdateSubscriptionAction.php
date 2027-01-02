<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Switches the alerts of an environment on or off for one person.
 */
final readonly class UpdateSubscriptionAction
{
    public function __construct(private LockAlertsAction $lock) {}

    public function __invoke(Environment $environment, User $user, bool $isOn): void
    {
        DB::transaction(function () use ($environment, $user, $isOn): void {
            // The team first, as wherever somebody is removed from it. Otherwise the switch could outlive the membership, and
            // work again unasked with a new one.
            $team = Team::query()->lockForUpdate()->find($environment->team_id);
            $setting = $team === null ? null : ($this->lock)($environment->id);

            if ($setting === null) {
                return;
            }

            $subscription = ['environment_id' => $environment->id, 'user_id' => $user->id];

            if (! $isOn) {
                DB::table('alert_subscriptions')->where($subscription)->delete();
            } elseif ($team->users()->whereKey($user->id)->exists()) {
                DB::table('alert_subscriptions')->insertOrIgnore([...$subscription, 'created_at' => now()]);
            }
        });
    }
}
