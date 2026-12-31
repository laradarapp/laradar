<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\WindowDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\EventScope;

/**
 * Counts the events of a type in every bucket of a window.
 */
final readonly class ChartEventsAction
{
    public function __construct(private ClickHouse $clickHouse) {}

    /**
     * @param  array<string, string>|null  $series  of the definition, in place of its own
     * @param  string|null  $group  the hash of the only group to count, or null for all
     * @return array{starts: list<int>, series: array<string, list<int>>} the start of each bucket, in seconds since
     *                                                                    the epoch, and one number for each in every
     *                                                                    series
     */
    public function __invoke(
        EventScope $scope,
        EventDefinition $definition,
        WindowDto $window,
        ?array $series = null,
        ?string $group = null,
    ): array {
        $series ??= $definition->series();

        $rows = $this->clickHouse->select(
            $scope,
            $definition->table($window),
            [
                // Windows start at a multiple of the width, so this is the start of the row's bucket.
                'intDiv(toUnixTimestamp(r.bucket), {width:UInt32}) * {width:UInt32} AS start',
                ...array_map(fn (string $sql, string $name): string => "{$sql} AS {$name}", $series, array_keys($series)),
            ],
            "{$definition->condition($group)} GROUP BY start",
            [
                'from' => $window->start,
                'until' => $window->end(),
                'width' => $window->width,
                ...($group === null ? [] : ['group' => $group]),
            ],
        );

        $starts = range($window->start, $window->end() - $window->width, $window->width);
        $filled = array_column($rows, null, 'start');
        $numbers = fn (string $name): array => array_map(fn (int $start): int => (int) ($filled[$start][$name] ?? 0), $starts);

        return [
            'starts' => $starts,
            'series' => array_combine(array_keys($series), array_map($numbers, array_keys($series))),
        ];
    }
}
