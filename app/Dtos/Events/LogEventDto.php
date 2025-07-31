<?php

declare(strict_types=1);

namespace App\Dtos\Events;

use App\Concerns\Arrayable;

final class LogEventDto
{
    use Arrayable;

    public function __construct(
        public float $timestamp,
        public ?string $deploy,
        public string $server,
        public string $trace_id,
        public string $execution_source,
        public string $execution_id,
        public string $execution_preview,
        public string $execution_stage,
        public ?string $user,
        public string $level,
        public string $message,
        public string $context,
        public string $extra,
    ) {}

    public static function fromArray(array $input): self
    {
        return new self(
            timestamp: (float) $input['timestamp'],
            deploy: $input['deploy'] ?? null,
            server: $input['server'],
            trace_id: $input['trace_id'],
            execution_source: $input['execution_source'],
            execution_id: $input['execution_id'],
            execution_preview: $input['execution_preview'],
            execution_stage: $input['execution_stage'],
            user: $input['user'] ?? null,
            level: $input['level'],
            message: $input['message'],
            context: $input['context'],
            extra: $input['extra'],
        );
    }
}
