<?php

declare(strict_types=1);

namespace App\Dtos\Events;

use App\Concerns\Arrayable;

final class RequestEventDto
{
    use Arrayable;

    public function __construct(
        public float $timestamp,
        public string $identifier,
        public string $deploy,
        public string $server,
        public string $_group,
        public string $trace_id,
        public string $user,
        public string $method,
        public string $url,
        public string $route_name,
        public string $route_methods,
        public string $route_domain,
        public string $route_path,
        public string $route_action,
        public string $ip,
        public int $duration,
        public int $status_code,
        public int $request_size,
        public int $response_size,
        public int $bootstrap,
        public int $before_middleware,
        public int $action,
        public int $render,
        public int $after_middleware,
        public int $sending,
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
        public string $exception_preview,
    ) {}

    public static function fromArray(array $input): self
    {
        return new self(
            timestamp: (float) $input['timestamp'],
            identifier: md5(implode('|', $input['route_methods']).'|'.$input['route_path']),
            deploy: $input['deploy'],
            server: $input['server'],
            _group: $input['_group'],
            trace_id: $input['trace_id'],
            user: $input['user'],
            method: $input['method'],
            url: $input['url'],
            route_name: $input['route_name'],
            route_methods: implode('|', $input['route_methods']),
            route_domain: $input['route_domain'],
            route_path: $input['route_path'],
            route_action: $input['route_action'],
            ip: $input['ip'],
            duration: (int) $input['duration'],
            status_code: (int) $input['status_code'],
            request_size: (int) $input['request_size'],
            response_size: (int) $input['response_size'],
            bootstrap: (int) $input['bootstrap'],
            before_middleware: (int) $input['before_middleware'],
            action: (int) $input['action'],
            render: (int) $input['render'],
            after_middleware: (int) $input['after_middleware'],
            sending: (int) $input['sending'],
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
            exception_preview: $input['exception_preview'],
        );
    }
}
