<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use App\DTOs\Environments\MonthsDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;
use Carbon\CarbonImmutable;

/**
 * Finds when events of an environment were first stored, as far back as receipts are kept. A ClickHouse failure is not caught:
 * "never" would be wrong.
 */
final readonly class FindFirstEventAction
{
    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @return CarbonImmutable|null null when there was none in the 90 days for which receipts are kept
     */
    public function __invoke(EventScope $scope): ?CarbonImmutable
    {
        [$row] = $this->clickHouse->select(
            $scope,
            'ingest_receipts',
            ['toUnixTimestamp(minOrNull(received_at)) AS first_event'],
            "AND received_at >= {since:DateTime('UTC')} AND event_count > 0",
            ['since' => MonthsDto::at(now())->since],
        );

        return $row['first_event'] === null ? null : CarbonImmutable::createFromTimestampUTC((int) $row['first_event']);
    }
}
