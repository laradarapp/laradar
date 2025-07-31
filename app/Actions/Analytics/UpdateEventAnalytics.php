<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Models\DailyEventCount;
use App\Models\Environment;
use Carbon\Carbon;

final class UpdateEventAnalytics
{
    public function handle(Environment $environment, int $eventCount): void
    {
        $record = DailyEventCount::query()
            ->where('environment_id', $environment->id)
            ->where('date', Carbon::today())
            ->first();

        if ($record) {
            $record->increment('count', $eventCount);

            return;
        }

        DailyEventCount::create([
            'environment_id' => $environment->id,
            'date' => Carbon::today(),
            'count' => $eventCount,
        ]);
    }
}
