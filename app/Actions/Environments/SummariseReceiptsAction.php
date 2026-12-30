<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use App\DTOs\Environments\MonthsDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\TeamEnvironmentsScope;
use Carbon\CarbonImmutable;

/**
 * Counts what each environment has sent, by the day it was stored. It reads receipts, because these are kept long enough
 * even when events are not. A ClickHouse failure is not caught: zeros would read as "no traffic".
 */
final readonly class SummariseReceiptsAction
{
    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @return array<string, array{
     *     this_month: int, last_month: int, last_month_so_far: int, last_event_at: string|null, days: list<int>,
     * }> by UUID, for every environment of the scope. `last_month_so_far` ends at this moment of last month, and `days`
     *    are the last 30, today included
     */
    public function __invoke(TeamEnvironmentsScope $scope): array
    {
        $months = MonthsDto::at(now());
        $rows = $this->clickHouse->select(
            $scope,
            'ingest_receipts',
            [
                'toString(environment_uuid) AS uuid',
                'toString(toDate(received_at)) AS day',
                'sum(event_count) AS events',
                "sumIf(event_count, received_at < {last_month_so_far:DateTime('UTC')}) AS events_so_far",
                'toUnixTimestamp(max(received_at)) AS last_event',
            ],
            // A batch whose records were all set aside has a receipt too.
            "AND received_at >= {since:DateTime('UTC')} AND event_count > 0 GROUP BY environment_uuid, day ORDER BY day",
            ['since' => $months->since, 'last_month_so_far' => $months->lastMonthSoFar],
        );

        $byEnvironment = array_fill_keys($scope->environmentUuids, []);

        foreach ($rows as $row) {
            $byEnvironment[$row['uuid']][$row['day']] = $row;
        }

        return array_map(fn (array $days): array => $this->figures($days, $months), $byEnvironment);
    }

    /**
     * @param  array<string, array<string, mixed>>  $days  by date, oldest first
     * @return array{this_month: int, last_month: int, last_month_so_far: int, last_event_at: string|null, days: list<int>}
     */
    private function figures(array $days, MonthsDto $months): array
    {
        $sum = fn (string $month, string $column): int => (int) array_sum(array_column(
            array_filter($days, fn (string $day): bool => str_starts_with($day, $month), ARRAY_FILTER_USE_KEY),
            $column,
        ));
        $newest = $days === [] ? null : (int) end($days)['last_event'];

        return [
            'this_month' => $sum($months->thisMonth, 'events'),
            'last_month' => $sum($months->lastMonth, 'events'),
            'last_month_so_far' => $sum($months->lastMonth, 'events_so_far'),
            'last_event_at' => $newest === null ? null : CarbonImmutable::createFromTimestampUTC($newest)->toJSON(),
            'days' => array_map(fn (string $day): int => (int) ($days[$day]['events'] ?? 0), $months->recentDays),
        ];
    }
}
