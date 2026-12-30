<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use App\DTOs\Environments\MonthsDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;
use Carbon\CarbonImmutable;

/**
 * Finds when events of an environment were last stored, as SummariseReceiptsAction does for all of them. A ClickHouse
 * failure is not caught: "never" would be wrong.
 */
final readonly class FindLastEventAction
{
    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @return string|null null when there was none in the 90 days for which receipts are kept
     */
    public function __invoke(EventScope $scope): ?string
    {
        [$row] = $this->clickHouse->select(
            $scope,
            'ingest_receipts',
            ['toUnixTimestamp(maxOrNull(received_at)) AS last_event'],
            "AND received_at >= {since:DateTime('UTC')} AND event_count > 0",
            ['since' => MonthsDto::at(now())->since],
        );

        return $row['last_event'] === null ? null : CarbonImmutable::createFromTimestampUTC((int) $row['last_event'])->toJSON();
    }
}
