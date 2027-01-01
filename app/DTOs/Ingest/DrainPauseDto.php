<?php

declare(strict_types=1);

namespace App\DTOs\Ingest;

/**
 * Why a drain batch is not finished yet, although nothing failed. Drain the same directory again afterwards.
 */
final readonly class DrainPauseDto
{
    /**
     * @param  list<array<string, string|float>>  $unfinished  what ClickHouse still works on for this batch. Empty when it
     *                                                         has to be asked first whether anything is running at all
     */
    public function __construct(public array $unfinished = []) {}
}
