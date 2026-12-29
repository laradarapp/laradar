<?php

declare(strict_types=1);

namespace App\DTOs\Ingest;

use Carbon\CarbonInterval;

final readonly class SpoolStatusDto
{
    /**
     * @var string|null the age of the oldest waiting batch as text, such as "12 minutes"
     */
    public ?string $oldestAge;

    /**
     * @param  int  $waiting  batches that are accepted but not in ClickHouse yet
     * @param  int|null  $oldestAgeSeconds  null when nothing is waiting
     * @param  int  $quarantined  drain batches plus files of records that were set aside
     */
    public function __construct(
        public int $waiting,
        public int $waitingBytes,
        public ?int $oldestAgeSeconds,
        public int $quarantined,
    ) {
        $this->oldestAge = $oldestAgeSeconds === null
            ? null
            : CarbonInterval::seconds($oldestAgeSeconds)->cascade()->forHumans(['parts' => 1]);
    }
}
