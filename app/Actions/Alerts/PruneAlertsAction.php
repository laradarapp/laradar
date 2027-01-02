<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Enums\AlertTrigger;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use Illuminate\Database\Eloquent\Builder;

/**
 * Deletes what was confirmed longer ago than events are kept, because nothing it leads to is there any more, but never before
 * two days are over. What has an end goes only once that is as long ago too. While it lasts it stays, or it would be found and
 * told again.
 */
final readonly class PruneAlertsAction
{
    /** Failures of the last day are looked at again in every round, and only their findings say that they are known. */
    private const int LEAST_DAYS = 2;

    /**
     * @param  int  $days  the checked retention, from AppServiceProvider
     */
    public function __construct(private int $days) {}

    public function __invoke(): void
    {
        $before = now()->subDays(max($this->days, self::LEAST_DAYS));
        $states = array_filter(AlertTrigger::cases(), fn (AlertTrigger $trigger): bool => $trigger->isState());

        AlertFinding::query()
            ->where('confirmed_at', '<', $before)
            ->where(fn (Builder $query) => $query->whereNotIn('trigger', $states)->orWhere('ended_at', '<', $before))
            ->delete();

        AlertMessage::query()->where('created_at', '<', $before)->whereDoesntHave('findings')->delete();
    }
}
