<?php

declare(strict_types=1);

namespace Tests;

use ClickHouseDB\Client;
use ClickHouseDB\Statement;
use ClickHouseDB\Transport\Stream;
use Closure;

/**
 * Talks to ClickHouse as the application does, and keeps what it was asked. A test can change or refuse any of it.
 */
final class WatchedClient extends Client
{
    /** @var list<array{sql: string, values: array<string, mixed>, query_id: string|null}> in the order in which they were sent */
    public array $sent = [];

    /** The answer to the last one. */
    public ?Statement $answer = null;

    /**
     * Called before each is sent, with its SQL and values. What it throws takes the place of an answer, and SQL that it
     * returns that of the original.
     *
     * @var (Closure(string, array<string, mixed>): ?string)|null
     */
    public ?Closure $before = null;

    public function selectWithParams(string $sql, array $params, array $querySettings = []): Statement
    {
        return $this->answer = parent::selectWithParams($this->watch($sql, $params, $querySettings), $params, $querySettings);
    }

    public function writeWithParams(string $sql, array $params, bool $exception = true, array $querySettings = []): Statement
    {
        return $this->answer = parent::writeWithParams($this->watch($sql, $params, $querySettings), $params, $exception, $querySettings);
    }

    public function streamWrite(Stream $stream, string $sql, array $bind = []): Statement
    {
        return $this->answer = parent::streamWrite($stream, $this->watch($sql), $bind);
    }

    /**
     * @return list<string> each insert, deletion and rebuild in short, such as "query_events", "delete" and "rebuild query"
     */
    public function changes(): array
    {
        $changes = [];

        foreach ($this->sent as ['sql' => $sql]) {
            if (preg_match('/^INSERT INTO event_rollups .* \'(\w+)\' AS source/s', $sql, $matches) === 1) {
                $changes[] = "rebuild {$matches[1]}";
            } elseif (preg_match('/^INSERT INTO (\w+) SETTINGS/', $sql, $matches) === 1) {
                $changes[] = $matches[1];
            } elseif (str_starts_with($sql, 'DELETE FROM event_rollups')) {
                $changes[] = 'delete';
            }
        }

        return $changes;
    }

    /**
     * @return list<string> the end of the token of each insert into a table, such as "query_events:2"
     */
    public function tokens(string $table): array
    {
        $tokens = [];

        foreach ($this->sent as ['sql' => $sql]) {
            if (preg_match("/^INSERT INTO {$table} SETTINGS insert_deduplication_token = '[^:]+:([^']+)'/", $sql, $matches) === 1) {
                $tokens[] = $matches[1];
            }
        }

        return $tokens;
    }

    /**
     * How often it was asked whether a statement is running.
     */
    public function questions(): int
    {
        return count(array_filter($this->sent, fn (array $sent): bool => str_contains($sent['sql'], 'FROM system.processes')));
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $settings
     */
    private function watch(string $sql, array $values = [], array $settings = []): string
    {
        $this->sent[] = ['sql' => $sql, 'values' => $values, 'query_id' => $settings['query_id'] ?? $this->settings()->get('query_id')];

        return ($this->before === null ? null : ($this->before)($sql, $values)) ?? $sql;
    }
}
