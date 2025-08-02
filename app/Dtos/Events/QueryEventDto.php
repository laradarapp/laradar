<?php

declare(strict_types=1);

namespace App\Dtos\Events;

use App\Concerns\Arrayable;

final class QueryEventDto
{
    use Arrayable;

    public function __construct(
        public float $timestamp,
        public string $identifier,
        public ?string $deploy,
        public string $server,
        public string $_group,
        public string $trace_id,
        public string $execution_source,
        public string $execution_id,
        public string $execution_preview,
        public string $execution_stage,
        public ?string $user,
        public string $sql,
        public ?string $file,
        public int $line,
        public int $duration,
        public string $connection,
    ) {}

    public static function fromArray(array $input): self
    {
        $sql = self::normaliseSql($input['sql']);

        return new self(
            timestamp: (float) $input['timestamp'],
            identifier: md5($sql.'|'.$input['connection']),
            deploy: $input['deploy'] ?? null,
            server: $input['server'],
            _group: $input['_group'],
            trace_id: $input['trace_id'],
            execution_source: $input['execution_source'],
            execution_id: $input['execution_id'],
            execution_preview: $input['execution_preview'],
            execution_stage: $input['execution_stage'],
            user: $input['user'] ?? null,
            sql: $sql,
            file: $input['file'] ?? '',
            line: (int) $input['line'],
            duration: (int) $input['duration'],
            connection: $input['connection'],
        );
    }

    private static function normaliseSql(string $sql): string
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
