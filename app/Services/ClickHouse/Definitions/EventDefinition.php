<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

use App\DTOs\Events\WindowDto;

/**
 * How the events of one type are grouped, counted, sorted and searched. Everything here is SQL, so it must stay
 * constant: nothing of a request may ever reach it.
 *
 * Read columns through the alias `r`. An alias shadows the column of the same name, in WHERE too.
 */
abstract readonly class EventDefinition
{
    /**
     * What the table needs beside the summary, as a join.
     */
    protected const string JOIN = '';

    private const string SUCCESS = "r.outcome IN ('1xx', '2xx', '3xx')";

    private const string CLIENT_ERROR = "r.outcome = '4xx'";

    private const string SERVER_ERROR = "r.outcome = '5xx'";

    /**
     * @return string the name of the events in the summary
     */
    abstract public function source(): string;

    /**
     * The same columns as the summary, by the minute instead of the hour, computed from the events. It must repeat what
     * the views in database/migrations do, or the shortest period would disagree with the others.
     *
     * @return string a query without conditions on the environment or time, which are added outside
     */
    abstract public function projection(): string;

    /**
     * @return array<string, string> the columns of the table by name, as aggregates over one group
     */
    abstract public function columns(): array;

    /**
     * @return list<string> the columns that a request may sort by
     */
    abstract public function sorts(): array;

    /**
     * @return string the column that the table sorts by, highest first, unless a request says otherwise
     */
    abstract public function defaultSort(): string;

    /**
     * @return list<string> what a search looks through, as SQL over the columns
     */
    abstract public function searched(): array;

    /**
     * @param  string  $when  the condition that limits them to one window
     * @return array<string, string> the figures above the table by name. `events` is always the number of events
     */
    abstract public function figures(string $when): array;

    /**
     * @return string the figure that is compared with the window before
     */
    abstract public function headline(): string;

    /**
     * @return array<string, string> what the chart stacks in each bar, by name
     */
    abstract public function series(): array;

    /**
     * @return string the summary or, for a window it is too coarse for, the projection
     */
    final public function table(WindowDto $window): string
    {
        return $window->needsRawEvents() ? "({$this->projection()}) AS r" : 'event_rollups AS r';
    }

    /**
     * @return string the same for the rows of the table, which may show more than the summary holds
     */
    final public function joinedTable(WindowDto $window): string
    {
        return $this->table($window).static::JOIN;
    }

    /**
     * Without the source, requests and exceptions of signed-in users would count twice.
     *
     * @param  string|null  $group  the hash of the only group to read, or null for all
     * @return string the condition that every read adds. It needs the values `from` and `until`, and `group` if there is
     *                one
     */
    final public function condition(?string $group = null): string
    {
        return "AND r.source = '{$this->source()}' "
            .($group === null ? '' : 'AND r.group_hash = {group:String} ')
            ."AND r.bucket >= {from:DateTime('UTC')} AND r.bucket < {until:DateTime('UTC')}";
    }

    final protected function events(string $when = '1'): string
    {
        return "sumIf(r.events, {$when})";
    }

    /**
     * @return array<string, string>
     */
    final protected function eventsByStatus(string $when = '1'): array
    {
        return [
            'success' => $this->events(self::SUCCESS." AND {$when}"),
            'client_errors' => $this->events(self::CLIENT_ERROR." AND {$when}"),
            'server_errors' => $this->events(self::SERVER_ERROR." AND {$when}"),
        ];
    }

    final protected function groups(string $when): string
    {
        return "uniqExactIf(r.group_hash, {$when})";
    }

    final protected function users(string $when = '1'): string
    {
        return "uniqMergeIf(r.unique_users, {$when})";
    }

    final protected function totalDuration(string $when = '1'): string
    {
        return "sumIf(r.duration_sum, {$when})";
    }

    final protected function averageDuration(string $when = '1'): string
    {
        return "intDivOrZero({$this->totalDuration($when)}, {$this->events($when)})";
    }

    final protected function longestDuration(string $when): string
    {
        return "maxIf(r.duration_max, {$when})";
    }

    final protected function p95Duration(string $when = '1'): string
    {
        return $this->percentile(1, $when);
    }

    final protected function p99Duration(string $when): string
    {
        return $this->percentile(2, $when);
    }

    /**
     * For a figure that means nothing without these events: "0 µs" would read as very fast.
     */
    final protected function nullWithout(string $when, string $figure): string
    {
        return "if({$this->events($when)} = 0, NULL, {$figure})";
    }

    /**
     * Without events a percentile is not a number, which JSON cannot hold.
     */
    private function percentile(int $position, string $when): string
    {
        return "toUInt64(ifNotFinite(round(quantilesTDigestMergeIf(0.95, 0.99)(r.duration_quantiles, {$when})[{$position}]), 0))";
    }
}
