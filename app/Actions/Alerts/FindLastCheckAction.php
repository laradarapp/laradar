<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\DTOs\Alerts\LastCheckDto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Finds out when alerts were last checked. Only a round in which every environment was answered counts.
 */
final readonly class FindLastCheckAction
{
    /** A round begins every minute. */
    private const int OVERDUE_AFTER_SECONDS = 600;

    public function __invoke(): LastCheckDto
    {
        $notifier = DB::table('alert_notifier')->sole();
        $at = $notifier->completed_at === null ? null : CarbonImmutable::parse($notifier->completed_at);
        $waitingSince = $at ?? CarbonImmutable::parse($notifier->created_at);

        return new LastCheckDto($at, $waitingSince, $waitingSince->addSeconds(self::OVERDUE_AFTER_SECONDS)->isPast());
    }
}
