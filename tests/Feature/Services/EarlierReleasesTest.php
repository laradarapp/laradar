<?php

declare(strict_types=1);

use App\DTOs\Events\UnreadableRecordException;
use App\Services\Spool\RecordDecoder;
use App\Services\Spool\SetAsideFile;

/*
 * What each release accepted, every later one must read: an upgrade may find it half stored, or in quarantine. Each
 * release adds a directory to tests/Releases, and nobody ever edits an earlier one:
 *
 *   written.ndjson      what the beacon of that time writes
 *   rows.ndjson         the row that release made of each of those lines
 *   tolerated.ndjson    what the decoder accepts beyond that
 *   records.set-aside   a file of quarantine/records as that release writes it
 *
 * The one exception is a directory called unreleased. It holds the samples of the next version, and may be edited until a
 * release renames it.
 */

const SAMPLE_ENVIRONMENT = '0b0f7a54-6d2f-4f0e-9d53-0c7f6c0a9b11';

/** Of each release, the types that its samples must hold. */
const RELEASES = [
    '0.1.0' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    // Reads and writes what 0.1.0 does.
    '0.2.0' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    // Adds what ran each event, the number of a job's attempt, the server, and the frames of an exception.
    '0.3.0' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    // Reads and writes what 0.3.0 does.
    '0.3.1' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    // Reads and writes what 0.3.0 does.
    '0.3.2' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    // Reads and writes what 0.3.0 does.
    '0.3.3' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    // Reads and writes what 0.3.0 does.
    '0.3.4' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    // Reads and writes what 0.3.0 does.
    '0.3.5' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    '0.3.6' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    '0.3.7' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    '0.3.8' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    '0.3.9' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
    '0.4.0' => [
        'cache_event', 'command', 'exception', 'job_attempt', 'log', 'mail', 'notification', 'outgoing_request', 'query',
        'queued_job', 'request', 'scheduled_task', 'user',
    ],
];

it('reads every record that a release accepted', function (string $release, array $types): void {
    $refused = [];

    foreach (['written', 'tolerated'] as $name) {
        $lines = file(base_path("tests/Releases/{$release}/{$name}.ndjson"), FILE_IGNORE_NEW_LINES);
        $records = array_map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR), $lines);
        // The samples are never edited, and today they may be too old to be stored.
        $sealedAt = (int) max(array_column($records, 'timestamp')) + 3_600 * 1_000_000;

        foreach ($lines as $index => $line) {
            try {
                $event = app(RecordDecoder::class)->decode($line, SAMPLE_ENVIRONMENT, $sealedAt);
                $problem = $event === null ? 'Skipped as too old.' : null;
                json_encode($event?->toRow(), JSON_THROW_ON_ERROR);
            } catch (UnreadableRecordException|JsonException $exception) {
                $problem = $exception->getMessage();
            }

            if ($problem !== null) {
                $refused["{$release}/{$name}.ndjson:".($index + 1)] = $problem;
            }
        }

        expect(collect($records)->pluck('type')->unique()->sort()->values()->all())->toBe($types, "{$release}/{$name}.ndjson");
    }

    expect($refused)->toBe([]);
})->with(array_map(fn (string $release): array => [$release, RELEASES[$release]], array_keys(RELEASES)));

it('reads into a record what the release did that accepted it', function (string $release): void {
    [$lines, $rows] = array_map(
        fn (string $name): array => file(base_path("tests/Releases/{$release}/{$name}.ndjson"), FILE_IGNORE_NEW_LINES),
        ['written', 'rows'],
    );

    expect($rows)->toHaveCount(count($lines));

    foreach ($lines as $index => $line) {
        $sealedAt = json_decode($line, true, flags: JSON_THROW_ON_ERROR)['timestamp'];
        $event = app(RecordDecoder::class)->decode($line, SAMPLE_ENVIRONMENT, $sealedAt);
        $row = json_decode(json_encode($event?->toRow(), JSON_THROW_ON_ERROR), true);
        $expected = json_decode($rows[$index], true, flags: JSON_THROW_ON_ERROR);

        // A column that a later release adds is not in the row of an earlier one.
        expect(array_intersect_key($row, $expected))->toBe($expected, "{$release}/written.ndjson:".($index + 1));
    }
})->with(array_keys(RELEASES));

it('stores the records of an earlier beacon with the defaults of the later columns', function (string $release): void {
    $caller = ['execution_type' => '', 'execution_name' => ''];
    $later = [
        'request' => ['server' => ''],
        'query' => $caller,
        'outgoing_request' => $caller,
        'exception' => ['frames' => '', ...$caller],
        'cache_event' => $caller,
        'log' => [],
        'user' => [],
        'queued_job' => $caller,
        'job_attempt' => ['attempt' => 0, 'server' => '', ...$caller],
        'command' => ['server' => ''],
        'scheduled_task' => ['server' => ''],
        'mail' => $caller,
        'notification' => $caller,
    ];
    [$lines, $rows] = array_map(
        fn (string $name): array => file(base_path("tests/Releases/{$release}/{$name}.ndjson"), FILE_IGNORE_NEW_LINES),
        ['written', 'rows'],
    );

    foreach ($lines as $index => $line) {
        $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        $row = app(RecordDecoder::class)->decode($line, SAMPLE_ENVIRONMENT, $record['timestamp'])->toRow();

        expect(array_diff_key($row, json_decode($rows[$index], true, flags: JSON_THROW_ON_ERROR)))->toBe($later[$record['type']]);
    }
})->with(['0.1.0', '0.2.0']);

it('knows every release that has samples', function (): void {
    expect(array_map(basename(...), glob(base_path('tests/Releases/*'))))->toBe(array_keys(RELEASES));
});

it('reads what a release set aside', function (string $release, array $entries): void {
    expect(iterator_to_array(app(SetAsideFile::class)->entries(base_path("tests/Releases/{$release}/records.set-aside"))))
        ->toBe($entries);
})->with([
    '0.1.0' => ['0.1.0', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.2.0' => ['0.2.0', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.3.0' => ['0.3.0', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.3.1' => ['0.3.1', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.3.2' => ['0.3.2', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.3.3' => ['0.3.3', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.3.4' => ['0.3.4', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.3.5' => ['0.3.5', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.3.6' => ['0.3.6', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.3.7' => ['0.3.7', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.3.8' => ['0.3.8', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.3.9' => ['0.3.9', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
    '0.4.0' => ['0.4.0', [
        [
            'line' => 3,
            'reason' => 'The record has an unknown version or type.',
            'data' => '{"v":1,"type":"broadcast","timestamp":1798539310123456,"channel":"orders"}',
        ],
        // A whole batch that was cut off.
        [
            'line' => 0,
            'reason' => 'The batch is damaged after line 1.',
            'data' => hex2bin('1f8b0800000000000013abaee5020006b0a1dd'),
        ],
    ]],
]);
