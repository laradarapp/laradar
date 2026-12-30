<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Services\ClickHouse\ClickHouseException;
use Closure;
use Inertia\DeferProp;
use Inertia\Inertia;

/**
 * Makes reads of ClickHouse into props that the browser asks for after it has opened the page.
 */
final readonly class DeferFiguresAction
{
    /**
     * @param  array<string, Closure(): array<string, mixed>>  $reads  by prop
     * @return array<string, DeferProp> each is null when ClickHouse is unavailable
     */
    public function __invoke(array $reads): array
    {
        $isUnavailable = false;

        // After the first failure the others are not tried: each would wait for a timeout of its own. The page says
        // that the figures are unavailable, because empty ones would read as "no traffic".
        $defer = function (Closure $read) use (&$isUnavailable): DeferProp {
            return Inertia::defer(function () use ($read, &$isUnavailable): ?array {
                if ($isUnavailable) {
                    return null;
                }

                try {
                    return $read();
                } catch (ClickHouseException $exception) {
                    report($exception);
                    $isUnavailable = true;

                    return null;
                }
            }, 'figures');
        };

        return array_map($defer, $reads);
    }
}
