<?php

declare(strict_types=1);

namespace App\Dtos\Events;

use App\Concerns\Arrayable;

final class ScheduledTaskEventDto
{
    use Arrayable;

    public function __construct(
        public float $timestamp,
        public string $identifier,
        public ?string $deploy,
        public string $server,
        public string $_group,
        public string $trace_id,
        public string $name,
        public string $cron,
        public string $timezone,
        public bool $without_overlapping,
        public bool $on_one_server,
        public bool $run_in_background,
        public bool $even_in_maintenance_mode,
        public string $status,
        public int $duration,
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
            name: $input['name'],
            cron: $input['cron'],
            timezone: $input['timezone'],
            without_overlapping: (bool) $input['without_overlapping'],
            on_one_server: (bool) $input['on_one_server'],
            run_in_background: (bool) $input['run_in_background'],
            even_in_maintenance_mode: (bool) $input['even_in_maintenance_mode'],
            status: $input['status'],
            duration: (int) $input['duration'],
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
