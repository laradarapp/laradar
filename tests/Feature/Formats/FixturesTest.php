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

it('gives every type of record exactly the specified fields and types', function (string $fixture, array $types, int $executions): void {
    $common = [
        'v' => 'int',
        'type' => 'string',
        'timestamp' => 'int',
        'trace_id' => 'string',
        'execution_id' => 'string',
    ];
    $specified = [
        'request' => [
            'duration' => 'int',
            'method' => 'string',
            'domain' => 'string',
            'path' => 'string',
            'status' => 'int',
            'user' => 'string',
        ],
        'query' => ['duration' => 'int', 'sql' => 'string', 'connection' => 'string'],
        'outgoing_request' => ['duration' => 'int', 'host' => 'string', 'status' => 'int'],
        'exception' => [
            'class' => 'string',
            'message' => 'string',
            'file' => 'string',
            'line' => 'int',
            'handled' => 'bool',
            'user' => 'string',
        ],
        'cache_event' => ['event' => 'string', 'key' => 'string'],
        'log' => [
            'level' => 'string',
            'message' => 'string',
            // Not an array: an empty context must be written as {}.
            'context' => 'stdClass',
            'execution_type' => 'string',
            'execution_name' => 'string',
        ],
        'user' => ['id' => 'string', 'name' => 'string', 'username' => 'string'],
        'queued_job' => ['job_id' => 'string', 'class' => 'string', 'queue' => 'string'],
        'job_attempt' => [
            'duration' => 'int',
            'job_id' => 'string',
            'class' => 'string',
            'queue' => 'string',
            'outcome' => 'string',
        ],
        'command' => ['duration' => 'int', 'name' => 'string', 'outcome' => 'string'],
        'scheduled_task' => ['duration' => 'int', 'name' => 'string', 'expression' => 'string', 'outcome' => 'string'],
        'mail' => ['duration' => 'int', 'class' => 'string'],
        'notification' => ['duration' => 'int', 'class' => 'string', 'channel' => 'string'],
    ];
    $caller = ['execution_type' => 'string', 'execution_name' => 'string'];
    // Written after the others.
    $optional = [
        'request' => ['server' => 'string'],
        'query' => $caller,
        'outgoing_request' => $caller,
        'exception' => ['frames' => 'array', ...$caller],
        'cache_event' => $caller,
        'queued_job' => $caller,
        'job_attempt' => ['attempt' => 'int', 'server' => 'string', ...$caller],
        'command' => ['server' => 'string'],
        'scheduled_task' => ['server' => 'string'],
        'mail' => $caller,
        'notification' => $caller,
    ];

    $records = array_map(
        fn (string $line): array => get_object_vars(json_decode($line, flags: JSON_THROW_ON_ERROR)),
        explode("\n", rtrim(formatFixture($fixture), "\n")),
    );

    expect(array_count_values(array_column($records, 'type')))->toEqual($types)
        ->and(array_unique(array_column($records, 'execution_id')))->toHaveCount($executions);

    $seen = [];

    foreach ($records as $record) {
        $fields = $specified[$record['type']];

        // The first sample of each type has every field, and only a second one may lack what ran it.
        if (isset($optional[$record['type']])) {
            $isWithout = isset($seen[$record['type']]) && ! array_key_exists('execution_type', $record)
                && in_array($record['type'], ['outgoing_request', 'mail'], true);
            $fields += $isWithout ? [] : $optional[$record['type']];
        }

        $seen[$record['type']] = true;

        // A run in the background and a skipped one have no duration.
        if ($record['type'] === 'scheduled_task' && $record['name'] !== 'tokens:prune') {
            unset($fields['duration']);
        }

        expect(array_map(get_debug_type(...), $record))->toBe([...$common, ...$fields])
            ->and($record['v'])->toBe(1)
            ->and(Str::isUuid($record['trace_id'], 7))->toBeTrue()
            ->and(Str::isUuid($record['execution_id'], 7))->toBeTrue()
            ->and($record['trace_id'])->toBe($records[0]['trace_id']);
    }
})->with([
    'a request' => ['chunk-all-types.ndjson', [
        'request' => 1,
        'query' => 1,
        'outgoing_request' => 2,
        'exception' => 1,
        'cache_event' => 1,
        'log' => 2,
        'user' => 1,
    ], 1],
    'background work' => ['chunk-background.ndjson', [
        'queued_job' => 1,
        'job_attempt' => 3,
        'command' => 2,
        'scheduled_task' => 3,
        'mail' => 2,
        'notification' => 1,
        'log' => 1,
        'exception' => 1,
    ], 10],
]);

it('shows the special values of the specification', function (): void {
    $records = collect(explode("\n", rtrim(formatFixture('chunk-all-types.ndjson'), "\n")))
        ->map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR));
    $contexts = $records->where('type', 'log')->pluck('context');

    expect($records->where('type', 'outgoing_request')->pluck('status')->all())->toBe([200, 0])
        ->and(formatFixture('chunk-all-types.ndjson'))->toContain('"context":{}')
        ->and($contexts[0])->toBe([])
        ->and($contexts[1]['payment']['card_number'])->toBe('[redacted]')
        ->and($contexts[1]['customer'])->toBe('Zoë Müller');
});

it('shows every outcome of background work', function (): void {
    $records = collect(explode("\n", rtrim(formatFixture('chunk-background.ndjson'), "\n")))
        ->map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR));

    expect($records->where('type', 'job_attempt')->pluck('outcome')->sort()->values()->all())->toBe(['failed', 'processed', 'released'])
        ->and($records->where('type', 'command')->pluck('outcome')->all())->toBe(['successful', 'failed'])
        ->and($records->where('type', 'scheduled_task')->pluck('outcome')->all())->toBe(['processed', 'processed', 'skipped'])
        ->and($records->where('type', 'mail')->pluck('class')->all())->toBe(['App\\Mail\\ReceiptMail', ''])
        ->and($records->firstWhere('type', 'log')['execution_type'])->toBe('scheduled_task')
        ->and($records->firstWhere('type', 'exception')['handled'])->toBeFalse()
        // A job's attempts are found by the id it was queued with.
        ->and($records->where('type', 'job_attempt')->pluck('job_id'))->toContain($records->firstWhere('type', 'queued_job')['job_id']);
});

it('leaves out once what ran an outgoing request and a mail', function (string $fixture, string $type): void {
    $callers = collect(explode("\n", rtrim(formatFixture($fixture), "\n")))
        ->map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR))
        ->where('type', $type)
        ->map(fn (array $record): bool => array_key_exists('execution_type', $record));

    expect($callers->values()->all())->toBe([true, false]);
})->with([
    ['chunk-all-types.ndjson', 'outgoing_request'],
    ['chunk-background.ndjson', 'mail'],
]);

it('shows a stack of frames without arguments or absolute paths', function (string $fixture): void {
    $exception = collect(explode("\n", rtrim(formatFixture($fixture), "\n")))
        ->map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR))
        ->firstWhere('type', 'exception');

    expect($exception['frames'])->not->toBeEmpty();

    foreach ($exception['frames'] as $frame) {
        expect(array_map(get_debug_type(...), $frame))
            ->toBe(['file' => 'string', 'line' => 'int', 'class' => 'string', 'function' => 'string'])
            ->and($frame['file'])->not->toStartWith('/');
    }

    // The location is one of them.
    expect(array_map(fn (array $frame): array => [$frame['file'], $frame['line']], $exception['frames']))
        ->toContain([$exception['file'], $exception['line']]);
})->with(['chunk-all-types.ndjson', 'chunk-background.ndjson']);
