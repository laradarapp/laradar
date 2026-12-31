<?php

declare(strict_types=1);

use App\Enums\Period;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->environmentUuid = (string) Str::uuid();
});

it('computes the same figures from the events as the summary holds', function (EventDefinition $definition, array $tables): void {
    $hour = now()->startOfHour()->subHours(2)->toImmutable();
    storeEventGroups($this->environmentUuid, $tables, [1 => 60, 2 => 45, 3 => 9], fn (int $number): DateTimeInterface => $hour
        ->addSeconds($number * 61 % 3_600)->addMicroseconds($number * 7_919));

    // Whatever the projection computes has to agree. The percentiles are estimates, so they may differ a little.
    $present = array_column($this->clickHouseRows("DESCRIBE ({$definition->projection()})"), 'name');
    $columns = array_intersect_key([
        'labels' => 'any(r.labels)',
        'events' => 'sum(r.events)',
        'duration_sum' => 'sum(r.duration_sum)',
        'duration_max' => 'max(r.duration_max)',
        'last_seen' => 'max(r.last_seen)',
        'unique_users' => 'uniqMerge(r.unique_users)',
        'latest_message' => 'max(r.latest_message)',
    ], array_flip($present));
    $figures = fn (string $table): array => $this->clickHouseRows(
        'SELECT toString(r.group_hash) AS hash, toString(r.outcome) AS outcome, '
        .implode(', ', array_map(fn (string $sql, string $name): string => "{$sql} AS {$name}", $columns, array_keys($columns)))
        ." FROM {$table} AS r WHERE environment_uuid = '{$this->environmentUuid}' AND source = '{$definition->source()}'"
        ." AND bucket >= toDateTime({$hour->getTimestamp()}) AND bucket < toDateTime({$hour->addHour()->getTimestamp()})"
        .' GROUP BY hash, outcome ORDER BY hash, outcome',
    );

    expect($figures("({$definition->projection()})"))->toBe($figures('event_rollups'))
        ->and(array_sum(array_column($figures('event_rollups'), 'events')))->toBe(114 * count($tables));
})->with('event definitions');

it('computes every column that the views fill', function (EventDefinition $definition, array $tables): void {
    $filled = array_column($this->clickHouseRows(
        "SELECT DISTINCT name FROM system.columns WHERE database = currentDatabase() AND table IN (
            SELECT name FROM system.tables WHERE database = currentDatabase() AND engine = 'MaterializedView'
                AND create_table_query LIKE '%\\'{$definition->source()}\\' AS source%'
        )",
    ), 'name');

    expect(array_column($this->clickHouseRows("DESCRIBE ({$definition->projection()})"), 'name'))
        ->toEqualCanonicalizing($filled)
        ->toContain('environment_uuid', 'source', 'group_hash', 'outcome', 'bucket', 'events', 'last_seen');
})->with('event definitions');

it('reads the last hour through the primary key and the day', function (EventDefinition $definition, array $tables): void {
    $this->travelTo(now()->startOfHour());
    storeEventGroups($this->environmentUuid, $tables, [1 => 2], fn (int $number): DateTimeInterface => now()->subDays($number * 2));

    $explained = implode("\n", array_column($this->clickHouseRows(
        "EXPLAIN indexes = 1 SELECT sum(r.events) FROM {$definition->table(Period::Hour->window(30))} "
        ."WHERE environment_uuid = '{$this->environmentUuid}' AND r.source = '{$definition->source()}' "
        .'AND r.bucket >= toDateTime('.now()->subHour()->getTimestamp().') AND r.bucket < toDateTime('.now()->addMinute()->getTimestamp().')',
    ), 'explain'));

    expect(preg_match_all('/PrimaryKey[\s│]+Keys:[\s│]+environment_uuid/u', $explained))->toBe(count($tables), $explained)
        ->and(preg_match_all('/Min-Max[\s│]+Keys:[\s│]+timestamp/u', $explained))->toBe(count($tables), $explained);
})->with('event definitions');

it('searches and sorts only what it lists', function (EventDefinition $definition): void {
    expect(array_diff($definition->sorts(), array_keys($definition->columns())))->toBe([])
        ->and($definition->sorts())->toContain($definition->defaultSort())
        ->and($definition->figures('1'))->toHaveKeys(['events', $definition->headline()]);
})->with('event definitions');

it('reads the events of a group through the whole primary key', function (EventDefinition&HasGroupPage $definition, array $tables): void {
    storeEventGroups($this->environmentUuid, $tables, [1 => 2], fn (): DateTimeInterface => now());

    $explained = implode("\n", array_column($this->clickHouseRows(
        'EXPLAIN indexes = 1 SELECT '.implode(', ', $definition->eventColumns())." FROM {$definition->eventTable()} "
        ."WHERE environment_uuid = '{$this->environmentUuid}' AND r.group_hash = '".md5('1')."' "
        .'AND r.timestamp >= toDateTime('.now()->subHour()->getTimestamp().') AND r.timestamp < toDateTime('.now()->addMinute()->getTimestamp().')',
    ), 'explain'));

    expect(preg_match_all('/PrimaryKey[\s│]+Keys:[\s│]+environment_uuid[\s│]+group_hash[\s│]+timestamp/u', $explained))
        ->toBe(count($tables), $explained);
})->with('definitions with a group page');

it('names a group and sorts its events by what it lists', function (EventDefinition&HasGroupPage $definition): void {
    expect(array_diff($definition->groupName(), array_keys($definition->columns())))->toBe([])
        ->and($definition->eventColumns())->toHaveKeys(['time', 'execution'])
        // Exceptions and cache events have no duration, although their tables have a column for it.
        ->and(array_key_exists('duration', $definition->eventColumns()))
        ->toBe(! in_array($definition->source(), ['exception', 'cache_event'], true));
})->with('definitions with a group page');
