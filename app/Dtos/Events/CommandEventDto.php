<?php

declare(strict_types=1);

namespace App\Dtos\Events;

use App\Concerns\Arrayable;

final class CommandEventDto
{
    use Arrayable;

    public function __construct(
        public float $timestamp,
        public string $identifier,
        public ?string $deploy,
        public string $server,
        public string $_group,
        public string $trace_id,
        public string $class,
        public string $name,
        public string $command,
        public int $exit_code,
        public int $duration,
        public int $bootstrap,
        public int $action,
        public int $terminating,
        public int $exceptions,
        public int $logs,
        public int $queries,
        public int $lazy_loads,
        public int $jobs_queued,
        public int $mail,
        public int $notifications,
        public int $outgoing_requests,
        public int $files_read,
        public int $files_written,
        public int $cache_events,
        public int $hydrated_models,
        public int $peak_memory_usage,
        public ?string $exception_preview,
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
            class: $input['class'],
            name: $input['name'],
            command: $input['command'],
            exit_code: (int) $input['exit_code'],
            duration: (int) $input['duration'],
            bootstrap: (int) $input['bootstrap'],
            action: (int) $input['action'],
            terminating: (int) $input['terminating'],
            exceptions: (int) $input['exceptions'],
            logs: (int) $input['logs'],
            queries: (int) $input['queries'],
            lazy_loads: (int) $input['lazy_loads'],
            jobs_queued: (int) $input['jobs_queued'],
            mail: (int) $input['mail'],
            notifications: (int) $input['notifications'],
            outgoing_requests: (int) $input['outgoing_requests'],
            files_read: (int) $input['files_read'],
            files_written: (int) $input['files_written'],
            cache_events: (int) $input['cache_events'],
            hydrated_models: (int) $input['hydrated_models'],
            peak_memory_usage: (int) $input['peak_memory_usage'],
            exception_preview: $input['exception_preview'] ?? null,
        );
    }
}
