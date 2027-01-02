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
     * @param  bool|null  $isFull  the disk has too little free space for the drainer to take more. null when nobody knows
     * @param  int|float|null  $freeBytes  of that disk. null when it cannot be read
     */
    public function __construct(
        public int $waiting,
        public int $waitingBytes,
        public ?int $oldestAgeSeconds,
        public int $quarantined,
        public ?bool $isFull = false,
        public int|float|null $freeBytes = null,
    ) {
        $this->oldestAge = $oldestAgeSeconds === null
            ? null
            : CarbonInterval::seconds($oldestAgeSeconds)->cascade()->forHumans(['parts' => 1]);
    }
}
