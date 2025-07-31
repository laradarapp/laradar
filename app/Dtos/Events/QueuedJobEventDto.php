<?php

declare(strict_types=1);

namespace App\Dtos\Events;

use App\Concerns\Arrayable;

final class QueuedJobEventDto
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
        public string $job_id,
        public string $name,
        public string $connection,
        public string $queue,
        public int $duration,
    ) {}

    public static function fromArray(array $input): self
    {
        return new self(
            timestamp: (float) $input['timestamp'],
            identifier: md5((string) $input['name']),
            deploy: $input['deploy'] ?? null,
            server: $input['server'],
            _group: $input['_group'],
            trace_id: $input['trace_id'],
            execution_source: $input['execution_source'],
            execution_id: $input['execution_id'],
            execution_preview: $input['execution_preview'],
            execution_stage: $input['execution_stage'],
            user: $input['user'] ?? null,
            job_id: $input['job_id'],
            name: $input['name'],
            connection: $input['connection'],
            queue: $input['queue'],
            duration: (int) $input['duration'],
        );
    }
}
