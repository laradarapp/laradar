<?php

declare(strict_types=1);

namespace App\Dtos\Events;

use App\Concerns\Arrayable;

final class ExceptionEventDto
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
        public string $class,
        public string $file,
        public int $line,
        public string $message,
        public string $code,
        public string $trace,
        public bool $handled,
        public string $php_version,
        public string $laravel_version,
    ) {}

    public static function fromArray(array $input): self
    {
        return new self(
            timestamp: (float) $input['timestamp'],
            identifier: md5(
                $input['class'] . '|' . $input['message'] . "|" . $input['file'] . ":" . $input['line']
            ),
            deploy: $input['deploy'] ?? null,
            server: $input['server'],
            _group: $input['_group'],
            trace_id: $input['trace_id'],
            execution_source: $input['execution_source'],
            execution_id: $input['execution_id'],
            execution_preview: $input['execution_preview'],
            execution_stage: $input['execution_stage'],
            user: $input['user'] ?? null,
            class: $input['class'],
            file: $input['file'],
            line: (int) $input['line'],
            message: $input['message'],
            code: (string) $input['code'],
            trace: $input['trace'],
            handled: (bool) $input['handled'],
            php_version: $input['php_version'],
            laravel_version: $input['laravel_version'],
        );
    }
}
