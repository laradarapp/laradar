<?php

declare(strict_types=1);

namespace App\Dtos\Events;

use App\Concerns\Arrayable;

final class OutgoingRequestEventDto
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
        public string $host,
        public string $method,
        public string $url,
        public int $duration,
        public int $request_size,
        public int $response_size,
        public int $status_code,
    ) {}

    public static function fromArray(array $input): self
    {
        return new self(
            timestamp: (float) $input['timestamp'],
            identifier: md5((string) $input['host']),
            deploy: $input['deploy'] ?? null,
            server: $input['server'],
            _group: $input['_group'],
            trace_id: $input['trace_id'],
            execution_source: $input['execution_source'],
            execution_id: $input['execution_id'],
            execution_preview: $input['execution_preview'],
            execution_stage: $input['execution_stage'],
            user: $input['user'] ?? null,
            host: $input['host'],
            method: $input['method'],
            url: $input['url'],
            duration: (int) $input['duration'],
            request_size: (int) $input['request_size'],
            response_size: (int) $input['response_size'],
            status_code: (int) $input['status_code'],
        );
    }
}
