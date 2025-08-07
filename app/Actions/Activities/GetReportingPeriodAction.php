<?php

declare(strict_types=1);

namespace App\Actions\Activities;

use Carbon\Carbon;

final class GetReportingPeriodAction
{
    public function handle(): array
    {
        $period = session('reporting_period') ?? '24H';
        $endDate = Carbon::now('UTC')->endOfHour();
        $startDate = $endDate->copy();

        if (preg_match('/^(\d+)([hd])$/i', $period, $matches)) {
            $value = (int) $matches[1];
            $unit = mb_strtolower($matches[2]);

            switch (mb_strtolower($unit)) {
                case 'h':
                    $startDate->subHours($value)->startOfHour();
                    break;
                case 'd':
                    $startDate->subDays($value)->startOfDay();
                    break;
            }
        }

        return [
            $startDate,
            $endDate,
        ];
    }
}
