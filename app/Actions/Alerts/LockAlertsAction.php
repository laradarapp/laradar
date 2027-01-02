<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Models\AlertSetting;
use App\Models\Environment;

/**
 * Locks the alerts of an environment until the end of the transaction. Whatever is stored about them takes these two locks
 * first, in this order, or the web process and the notifier could wait for each other.
 */
final readonly class LockAlertsAction
{
    /**
     * @return AlertSetting|null null when the environment has been deleted
     */
    public function __invoke(int $environmentId): ?AlertSetting
    {
        // Keeps it from being deleted meanwhile, and lets everything else be changed.
        $isThere = Environment::query()->whereKey($environmentId)->lock('for key share')->value('id') !== null;

        if (! $isThere) {
            return null;
        }

        AlertSetting::query()->insertOrIgnore(['environment_id' => $environmentId, 'created_at' => now()]);

        return AlertSetting::query()->lockForUpdate()->findOrFail($environmentId);
    }
}
