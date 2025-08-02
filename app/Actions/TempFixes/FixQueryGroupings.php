<?php

declare(strict_types=1);

namespace App\Actions\TempFixes;

use App\Models\EventGrouping;
use App\Models\QueryEvent;

final class FixQueryGroupings
{
    public function handle(): void
    {
        $queries = QueryEvent::query()->get(['id', 'sql', 'connection']);
        foreach ($queries as $query) {
            $newSql = $this->normaliseSql($query->sql);
            $query->update([
                'sql' => $newSql,
                'identifier' => md5($newSql.'|'.$query->connection),
            ]);
        }

        EventGrouping::truncate();
    }

    private function normaliseSql(string $sql): string
    {
        $patterns = [
            '/\+\s*\d+/' => '+ ?',
            '/-\s*\d+/' => '- ?',
            '/\/\s*\d+/' => '/ ?',
            '/%\s*\d+/' => '% ?',
            '/\bin\s*\(\s*[^)]+\s*\)/i' => 'in (?)',
            '/\blimit\s+\d+/i' => 'limit ?',
            '/\boffset\s+\d+/i' => 'offset ?',
        ];

        foreach ($patterns as $pattern => $replacement) {
            $sql = preg_replace($pattern, $replacement, (string) $sql);
        }

        return $sql;
    }
}
