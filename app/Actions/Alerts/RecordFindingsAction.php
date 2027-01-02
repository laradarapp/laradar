<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\DTOs\Alerts\CandidateDto;
use App\DTOs\Alerts\VerdictDto;
use App\Enums\AlertTrigger;
use App\Models\AlertFinding;

/**
 * Stores what a look has found. To be called in a transaction that holds the lock of the environment, or for the install that
 * of the notifier's row.
 *
 * What is found is suspected first, and confirmed only when a later look finds it again: while the drainer repairs the
 * summary, its counts are too low, and an old exception can look new.
 */
final readonly class RecordFindingsAction
{
    /** For how long a flood of new exceptions that goes on is the same finding. */
    private const int FLOOD_HOURS = 24;

    /**
     * @param  int|null  $environmentId  null for the install
     */
    public function __invoke(?int $environmentId, VerdictDto ...$verdicts): void
    {
        foreach ($verdicts as $verdict) {
            $candidates = array_column($verdict->candidates, null, 'subject');
            $suspected = AlertFinding::query()->where('environment_id', $environmentId)->where('trigger', $verdict->trigger)->whereNull('confirmed_at')->get();

            foreach ($suspected as $finding) {
                $candidate = $candidates[$finding->subject] ?? null;
                unset($candidates[$finding->subject]);

                if ($candidate !== null) {
                    if ($finding->suspected_at->addSeconds($verdict->lastsSeconds)->lessThanOrEqualTo(now())) {
                        $this->confirm($finding, $candidate);
                    }
                } elseif (! in_array($finding->subject, $verdict->unknown, true)) {
                    $finding->delete();
                }
            }

            $this->suspect($environmentId, $verdict->trigger, array_values($candidates));

            AlertFinding::query()->whereKey($verdict->over)->whereNull('ended_at')->update(['ended_at' => now()]);
        }
    }

    /**
     * It takes the hour and the figures of this look.
     */
    private function confirm(AlertFinding $finding, CandidateDto $candidate): void
    {
        $others = AlertFinding::query()
            ->where('environment_id', $finding->environment_id)
            ->where('trigger', $finding->trigger)
            ->where('subject', $finding->subject)
            ->whereNotNull('confirmed_at');

        $isFlood = $finding->trigger === AlertTrigger::NewException && $finding->subject === AlertFinding::TOO_MANY;
        $thisHour = now()->toImmutable()->startOfHour();

        if ($isFlood) {
            $sameFlood = (clone $others)->where('hour', '>', now()->subHours(self::FLOOD_HOURS))->latest('hour')->first();

            if ($sameFlood !== null) {
                $finding->delete();
                $sameFlood->update(['covers_until' => $thisHour]);

                return;
            }
        }

        // A second one for the same hour would fail the environment in every round.
        if ((clone $others)->where('hour', $candidate->hour)->exists()) {
            $finding->delete();

            return;
        }

        $finding->update([
            'hour' => $candidate->hour,
            'covers_until' => $isFlood ? $thisHour : $candidate->hour,
            'data' => $candidate->data,
            'confirmed_at' => now(),
        ]);
    }

    /**
     * @param  list<CandidateDto>  $candidates
     */
    private function suspect(?int $environmentId, AlertTrigger $trigger, array $candidates): void
    {
        AlertFinding::query()->insertOrIgnore(array_map(fn (CandidateDto $candidate): array => [
            'environment_id' => $environmentId,
            'trigger' => $trigger->value,
            'subject' => $candidate->subject,
            'hour' => $candidate->hour,
            'covers_until' => $candidate->hour,
            'data' => json_encode($candidate->data, JSON_THROW_ON_ERROR),
            'suspected_at' => now(),
        ], $candidates));
    }
}
