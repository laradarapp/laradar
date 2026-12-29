<?php

declare(strict_types=1);

use Illuminate\Support\Str;

it('joins the sample chunks into the sample batch', function (): void {
    $batch = '';

    foreach (['chunk-requests.ndjson', 'chunk-no-final-newline.ndjson'] as $name) {
        $chunk = formatFixture($name);
        $batch .= str_ends_with($chunk, "\n") ? $chunk : $chunk."\n";
    }

    expect(formatFixture('chunk-no-final-newline.ndjson'))->not->toEndWith("\n")
        ->and($batch)->toBe(formatFixture('batch.ndjson'));
});

it('compresses the sample batch', function (): void {
    expect(gzdecode(formatFixture('batch.ndjson.gz')))->toBe(formatFixture('batch.ndjson'));
});

it('describes the sample ingest request', function (): void {
    $request = json_decode(formatFixture('ingest-request.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($request)->toHaveKeys(['method', 'path', 'batch_id', 'content_sha256'])
        ->and($request['method'])->toBe('POST')
        ->and($request['path'])->toBe('/api/v1/ingest')
        ->and(Str::isUuid($request['batch_id'], 7))->toBeTrue()
        ->and($request['content_sha256'])->toBe(hash('sha256', formatFixture('batch.ndjson.gz')));
});

it('gives every sample record exactly the specified fields and types', function (): void {
    $records = array_map(
        fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
        explode("\n", rtrim(formatFixture('batch.ndjson'), "\n")),
    );

    expect($records)->toHaveCount(4);

    foreach ($records as $record) {
        expect(array_map(get_debug_type(...), $record))->toBe([
            'v' => 'int',
            'type' => 'string',
            'timestamp' => 'int',
            'trace_id' => 'string',
            'execution_id' => 'string',
            'duration' => 'int',
            'method' => 'string',
            'domain' => 'string',
            'path' => 'string',
            'status' => 'int',
        ])
            ->and($record['v'])->toBe(1)
            ->and($record['type'])->toBe('request')
            ->and(Str::isUuid($record['trace_id'], 7))->toBeTrue()
            ->and(Str::isUuid($record['execution_id'], 7))->toBeTrue();
    }
});
