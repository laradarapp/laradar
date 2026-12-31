<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\WindowDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\EventScope;

/**
 * Computes the figures of an event type over a window, and its headline over the window before.
 */
final readonly class SummariseEventsAction
{
    private const string CURRENT = "r.bucket >= {start:DateTime('UTC')}";

    private const string PREVIOUS = "r.bucket < {start:DateTime('UTC')}";

    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  string|null  $group  the hash of the only group to summarise, or null for all
     * @return array<string, int|null> the definition's figures by name. `previous` is the headline of the window
     *                                 before, or null if there is no comparison
     */
    public function __invoke(EventScope $scope, EventDefinition $definition, WindowDto $window, ?string $group = null): array
    {
        $figures = [
            ...$definition->figures(self::CURRENT),
            'previous' => $definition->figures(self::PREVIOUS)[$definition->headline()],
        ];

        [$row] = $this->clickHouse->select(
            $scope,
            $definition->table($window),
            array_map(fn (string $sql, string $name): string => "{$sql} AS {$name}", $figures, array_keys($figures)),
            $definition->condition($group),
            [
                'from' => $window->previousStart ?? $window->start,
                'start' => $window->start,
                'until' => $window->end(),
                ...($group === null ? [] : ['group' => $group]),
            ],
        );

        return [
            ...array_map(intval(...), $row),
            ...($window->previousStart === null ? ['previous' => null] : []),
        ];
    }
}
