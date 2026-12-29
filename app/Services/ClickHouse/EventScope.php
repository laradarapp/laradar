<?php

declare(strict_types=1);

namespace App\Services\ClickHouse;

use App\Models\Environment;

/**
 * Limits an event read to one environment. Build it only after the policy check: a scope proves that a
 * boundary exists, not that it is the right one. It must never be built from a request value.
 */
final readonly class EventScope
{
    private function __construct(public string $environmentUuid) {}

    public static function forEnvironment(Environment $environment): self
    {
        return new self($environment->uuid);
    }
}
