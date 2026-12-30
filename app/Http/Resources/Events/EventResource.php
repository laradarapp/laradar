<?php

declare(strict_types=1);

namespace App\Http\Resources\Events;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of an event table, as ClickHouse returns it.
 *
 * @property array<string, mixed> $resource
 */
abstract class EventResource extends JsonResource
{
    /**
     * ClickHouse writes "2026-12-29 10:15:00.123456", and every column is in UTC.
     *
     * @return string|null null when what it is the time of never happened
     */
    final protected function time(string $column): ?string
    {
        $time = $this->resource[$column];

        return $time === null ? null : str_replace(' ', 'T', $time).'Z';
    }
}
