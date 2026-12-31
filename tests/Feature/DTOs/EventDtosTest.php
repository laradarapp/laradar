<?php

declare(strict_types=1);

use App\DTOs\Events\CacheEventDto;
use App\DTOs\Events\CommandEventDto;
use App\DTOs\Events\EventDto;
use App\DTOs\Events\ExceptionEventDto;
use App\DTOs\Events\JobAttemptEventDto;
use App\DTOs\Events\LogEventDto;
use App\DTOs\Events\MailEventDto;
use App\DTOs\Events\NotificationEventDto;
use App\DTOs\Events\OutgoingRequestEventDto;
use App\DTOs\Events\QueryEventDto;
use App\DTOs\Events\QueuedJobEventDto;
use App\DTOs\Events\RequestEventDto;
use App\DTOs\Events\ScheduledTaskEventDto;
use App\DTOs\Events\UnreadableRecordException;
use App\DTOs\Events\UserDetailsDto;
use App\Services\Spool\JsonObject;
use App\Services\Spool\RecordDecoder;
use Illuminate\Support\Str;

/**
 * The first record of a type in the golden chunks, with some changes, as a row.
 *
 * @param  class-string<EventDto>  $class
 */
function eventRow(string $class, string $type, array $changes = [], ?string $without = null): array
{
    foreach (explode("\n", trim(formatFixture('chunk-all-types.ndjson').formatFixture('chunk-background.ndjson'))) as $line) {
        $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

        if ($record['type'] === $type) {
            $record = [...$record, ...$changes];
            unset($record[$without ?? '']);

            // Infinity, for which the tests use it, has no JSON. Only a log line reads its text.
            $line = (string) json_encode($record, JSON_PARTIAL_OUTPUT_ON_ERROR);

            return $class::fromRecord('0b8f7a52-6f0e-4c39-9d52-2f1f0a8f4c11', $record, $line)->toRow();
        }
    }
}

dataset('fields', function (): iterable {
    $common = ['timestamp' => 'number', 'trace_id' => 'text', 'execution_id' => 'text'];

    foreach ([
        [QueryEventDto::class, 'query', ['duration' => 'number', 'sql' => 'text', 'connection' => 'text']],
        [OutgoingRequestEventDto::class, 'outgoing_request', ['duration' => 'number', 'host' => 'text', 'status' => 'number']],
        [ExceptionEventDto::class, 'exception', [
            'class' => 'text', 'message' => 'text', 'file' => 'text', 'line' => 'number', 'handled' => 'boolean',
        ]],
        [CacheEventDto::class, 'cache_event', ['event' => 'choice', 'key' => 'text']],
        [LogEventDto::class, 'log', [
            'level' => 'text', 'message' => 'text', 'context' => 'object', 'execution_type' => 'text', 'execution_name' => 'text',
        ]],
        [UserDetailsDto::class, 'user', ['id' => 'text', 'name' => 'text', 'username' => 'text']],
        [QueuedJobEventDto::class, 'queued_job', ['job_id' => 'text', 'class' => 'text', 'queue' => 'text']],
        [JobAttemptEventDto::class, 'job_attempt', [
            'duration' => 'number', 'job_id' => 'text', 'class' => 'text', 'queue' => 'text', 'outcome' => 'choice',
        ]],
        [CommandEventDto::class, 'command', ['duration' => 'number', 'name' => 'text', 'outcome' => 'choice']],
        [ScheduledTaskEventDto::class, 'scheduled_task', [
            'duration' => 'optional number', 'name' => 'text', 'expression' => 'text', 'outcome' => 'choice',
        ]],
        [MailEventDto::class, 'mail', ['duration' => 'number', 'class' => 'text']],
        [NotificationEventDto::class, 'notification', ['duration' => 'number', 'class' => 'text', 'channel' => 'text']],
    ] as [$class, $type, $fields]) {
        foreach ([...($type === 'user' ? ['timestamp' => 'number'] : $common), ...$fields] as $field => $kind) {
            yield "{$type}: {$field}" => [$class, $type, $field, $kind];
        }
    }
});

it('refuses a record with a missing or wrongly typed field, and names the field but not the value', function (string $class, string $type, string $field, string $kind): void {
    $refusal = function (UnreadableRecordException $exception) use ($field): void {
        expect($exception->getMessage())->toContain("The record's {$field} ")->not->toContain('marker');
    };
    $wrong = match ($kind) {
        'number' => ['marker', '', true, ['marker'], null],
        'optional number' => ['marker', '', true, ['marker']],
        'text' => [true, ['marker'], null],
        'choice' => ['marker', 5, true, ['marker'], null],
        'boolean' => ['marker', '1', 2, 1.5, ['marker'], null],
        'object' => ['marker', 5, true, null],
    };

    if ($kind === 'optional number') {
        expect(eventRow($class, $type, without: $field))->toBe(eventRow($class, $type, [$field => null]));
    } else {
        expect(fn () => eventRow($class, $type, without: $field))->toThrow($refusal);
    }

    foreach ($wrong as $value) {
        expect(fn () => eventRow($class, $type, [$field => $value]))->toThrow($refusal);
    }
})->with('fields');

it('never gives a row that cannot be sent, whatever number a field holds', function (string $class, string $type, string $field, string $kind): void {
    if (! in_array($kind, ['number', 'optional number', 'text'], true)) {
        expect(fn () => eventRow($class, $type, [$field => json_decode('1e999')]))->toThrow(UnreadableRecordException::class);

        return;
    }

    $column = $field === 'id' ? 'user_id' : $field;
    $limits = ['timestamp' => ['1970-01-01 00:00:00.000000', '2149-06-06 23:59:59.999999'], 'status' => [0, 65_535], 'line' => [0, 4_294_967_295]];
    [$least, $most] = $kind === 'text' ? ['-INF', 'INF'] : $limits[$field] ?? [0, PHP_INT_MAX];

    // PHP reads 1e999 as infinity.
    $highest = eventRow($class, $type, [$field => json_decode('1e999')]);
    $lowest = eventRow($class, $type, [$field => json_decode('-1e999')]);

    expect($highest[$column])->toBe($most)
        ->and($lowest[$column])->toBe($least)
        ->and(json_encode([$highest, $lowest], JSON_THROW_ON_ERROR))->toBeString();
})->with('fields');

it('refuses a record of another version or type', function (string $class, string $type): void {
    foreach ([['v' => 2], ['v' => null], ['type' => 'marker'], ['type' => null]] as $changes) {
        expect(fn () => eventRow($class, $type, $changes))
            ->toThrow(UnreadableRecordException::class, 'The record has an unknown version or type.');
    }
})->with([
    [QueryEventDto::class, 'query'],
    [OutgoingRequestEventDto::class, 'outgoing_request'],
    [ExceptionEventDto::class, 'exception'],
    [CacheEventDto::class, 'cache_event'],
    [LogEventDto::class, 'log'],
    [UserDetailsDto::class, 'user'],
    [QueuedJobEventDto::class, 'queued_job'],
    [JobAttemptEventDto::class, 'job_attempt'],
    [CommandEventDto::class, 'command'],
    [ScheduledTaskEventDto::class, 'scheduled_task'],
    [MailEventDto::class, 'mail'],
    [NotificationEventDto::class, 'notification'],
]);

it('never takes the environment from the record', function (string $class, string $type): void {
    $changes = ['environment' => 'other', 'environment_uuid' => 'other', 'new_field' => ['a' => 1]];

    expect(eventRow($class, $type, $changes))->toBe(eventRow($class, $type));
})->with([
    [RequestEventDto::class, 'request'],
    [QueryEventDto::class, 'query'],
    [OutgoingRequestEventDto::class, 'outgoing_request'],
    [ExceptionEventDto::class, 'exception'],
    [CacheEventDto::class, 'cache_event'],
    [LogEventDto::class, 'log'],
    [UserDetailsDto::class, 'user'],
    [QueuedJobEventDto::class, 'queued_job'],
    [JobAttemptEventDto::class, 'job_attempt'],
    [CommandEventDto::class, 'command'],
    [ScheduledTaskEventDto::class, 'scheduled_task'],
    [MailEventDto::class, 'mail'],
    [NotificationEventDto::class, 'notification'],
]);

it('groups by what identifies the event, and by nothing else', function (string $class, string $type, array $same, array $others): void {
    $hash = eventRow($class, $type)['group_hash'];

    expect(eventRow($class, $type, $same)['group_hash'])->toBe($hash);

    foreach ($others as $field => $value) {
        expect(eventRow($class, $type, [$field => $value])['group_hash'])->not->toBe($hash);
    }
})->with([
    [QueryEventDto::class, 'query', ['duration' => 5], ['sql' => 'select 1', 'connection' => 'mysql']],
    [OutgoingRequestEventDto::class, 'outgoing_request', ['duration' => 5, 'status' => 0], ['host' => 'other.example.com']],
    [
        ExceptionEventDto::class, 'exception',
        ['message' => 'Other', 'handled' => false, 'user' => ''],
        ['class' => 'Other', 'file' => 'app/Other.php', 'line' => 43],
    ],
    [CacheEventDto::class, 'cache_event', ['event' => 'miss'], ['key' => 'other']],
    [QueuedJobEventDto::class, 'queued_job', ['job_id' => 'other'], ['class' => 'Other', 'queue' => 'other']],
    [
        JobAttemptEventDto::class, 'job_attempt',
        ['job_id' => 'other', 'duration' => 5, 'outcome' => 'failed'],
        ['class' => 'Other', 'queue' => 'other'],
    ],
    [CommandEventDto::class, 'command', ['duration' => 5, 'outcome' => 'failed'], ['name' => 'other']],
    [
        ScheduledTaskEventDto::class, 'scheduled_task',
        ['duration' => null, 'outcome' => 'skipped'],
        ['name' => 'other', 'expression' => '0 0 * * *'],
    ],
    [MailEventDto::class, 'mail', ['duration' => 5], ['class' => 'Other']],
    [NotificationEventDto::class, 'notification', ['duration' => 5], ['class' => 'Other', 'channel' => 'other']],
]);

it('gives lists of any length one group', function (string $sql, string $expected): void {
    expect(eventRow(QueryEventDto::class, 'query', ['sql' => $sql])['sql'])->toBe($expected);
})->with([
    'one placeholder' => ['select * from "a" where "id" in (?)', 'select * from "a" where "id" in (?)'],
    'three' => ['select * from "a" where "id" in (?, ?, ?)', 'select * from "a" where "id" in (?)'],
    '10,900' => [
        fn (): string => 'select * from "a" where "id" in ('.implode(', ', array_fill(0, 10_900, '?')).') and "b" = ?',
        'select * from "a" where "id" in (?) and "b" = ?',
    ],
    'numbers and text' => ["select 1 where a IN (1, -2.5,'it''s', :name, $1)", 'select 1 where a in (?)'],
    'cut off after a value' => ['select 1 where a in (?, ?', 'select 1 where a in (?)'],
    'cut off after a comma' => ['select 1 where a in (?, ?, ', 'select 1 where a in (?)'],
    'two lists' => ['select 1 where a in (?, ?) or b not in (?, ?)', 'select 1 where a in (?) or b not in (?)'],
    'a sub-select' => ['select 1 where a in (select id from b)', 'select 1 where a in (select id from b)'],
    'layout' => ["select *\n    from a\t where  b = ?", 'select * from a where b = ?'],
    'a column whose name ends with it' => ['select min (1)', 'select min (1)'],
]);

it('keeps letters whole whatever the locale', function (): void {
    $locale = setlocale(LC_CTYPE, '0');

    try {
        // In these locales, one byte of "à" is a space for an expression that reads bytes.
        expect(setlocale(LC_CTYPE, 'en_US.UTF-8', 'C.UTF-8', 'en_US.utf8'))->not->toBeFalse()
            ->and(eventRow(QueryEventDto::class, 'query', ['sql' => 'select "voilà"  from "à"'])['sql'])
            ->toBe('select "voilà" from "à"');
    } finally {
        setlocale(LC_CTYPE, $locale);
    }
});

it('keeps the context of a log line as a JSON object', function (string $context, string $expected): void {
    // Its text can hold what json_encode() cannot write.
    $line = str_replace('"CONTEXT"', $context, eventRecord('log', ['context' => 'CONTEXT']));
    $event = app(RecordDecoder::class)->decode($line, (string) Str::uuid(), (int) now()->getPreciseTimestamp(6));

    expect($event->toRow()['context'])->toBe($expected);
})->with([
    'empty' => ['{}', '{}'],
    'numbered keys' => ['{"0":"a","1":"b"}', '{"0":"a","1":"b"}'],
    'nested' => ['{"user":{"name":"Zoë","tags":["a/b",1.0,null,true]}}', '{"user":{"name":"Zoë","tags":["a/b",1.0,null,true]}}'],
    'what PHP cannot hold' => [
        '{"a":{},"b":{"0":1},"n":12345678901234567890,"c":[],"d":1e999}',
        '{"a":{},"b":{"0":1},"n":12345678901234567890,"c":[],"d":1e999}',
    ],
    'the name of a private property' => ['{"\u0000App\\\\User\u0000name":"x"}', '{"\u0000App\\\\User\u0000name":"x"}'],
    'brackets and quotes in text' => ['{"a":"}],\\"context\\":{","b":"\\\\"}', '{"a":"}],\\"context\\":{","b":"\\\\"}'],
    'a list' => ['[]', '{}'],
    'a list with a space' => ["[ \n]", '{}'],
    'a list with values' => [
        '["a",{},[],12345678901234567890,1e999,"]"]',
        '{"list":["a",{},[],12345678901234567890,1e999,"]"]}',
    ],
]);

it('finds the context wherever it is, and however its name is written', function (string $line, string $expected): void {
    expect(JsonObject::member($line, 'context'))->toBe($expected);
})->with([
    'last' => ['{"a":{"context":1},"b":["context",{"context":2}],"context": {"c":3} }', '{"c":3}'],
    'first' => ["{\n\"context\" :\t{\"c\":3}\n, \"a\":\"context\"}", '{"c":3}'],
    'escaped' => ['{"conte\u0078t":{"c":3}}', '{"c":3}'],
    // As json_decode() does.
    'twice' => ['{"context":{"c":1},"context":{"c":3}}', '{"c":3}'],
]);

it('takes no more space for a list as context than the line did', function (string $value): void {
    $list = '['.implode(',', array_fill(0, intdiv(262_000, strlen($value) + 1), $value)).']';
    $line = str_replace('"CONTEXT"', $list, eventRecord('log', ['context' => 'CONTEXT']));
    $context = LogEventDto::fromRecord('0b8f7a52-6f0e-4c39-9d52-2f1f0a8f4c11', json_decode($line, true), $line)->context;

    expect(strlen($context))->toBe(strlen($list) + strlen('{"list":}'));
})->with(['0', '{}', '"é"']);

it('reads whether an exception was handled', function (mixed $handled, int $expected): void {
    expect(eventRow(ExceptionEventDto::class, 'exception', ['handled' => $handled])['handled'])->toBe($expected);
})->with([[true, 1], [false, 0], [1, 1], [0, 0]]);

it('takes an exception without a user for that of a guest', function (): void {
    expect(eventRow(ExceptionEventDto::class, 'exception', without: 'user')['user'])->toBe('')
        ->and(eventRow(ExceptionEventDto::class, 'exception', ['user' => null])['user'])->toBe('')
        ->and(eventRow(ExceptionEventDto::class, 'exception', ['user' => 5])['user'])->toBe('5');
});

it('refuses a user without an id', function (): void {
    eventRow(UserDetailsDto::class, 'user', ['id' => '']);
})->throws(UnreadableRecordException::class, "The record's id is empty.");

it('gives a queued job and its attempts one group', function (): void {
    $job = ['class' => 'App\\Jobs\\A', 'queue' => 'high'];
    $attempt = fn (array $changes = []): string => eventRow(JobAttemptEventDto::class, 'job_attempt', [...$job, ...$changes])['group_hash'];

    expect(eventRow(QueuedJobEventDto::class, 'queued_job', $job)['group_hash'])
        ->toBe($attempt())
        ->not->toBe($attempt(['queue' => 'low']));
});

it('tells a run without a duration from one that took no time', function (?int $duration, int $isTimed): void {
    expect(eventRow(ScheduledTaskEventDto::class, 'scheduled_task', ['duration' => $duration]))
        ->toMatchArray(['duration' => 0, 'is_timed' => $isTimed]);
})->with([[null, 0], [0, 1]]);

dataset('later fields', function (): iterable {
    foreach ([
        [RequestEventDto::class, 'request', ['server']],
        [QueryEventDto::class, 'query', ['execution_type', 'execution_name']],
        [OutgoingRequestEventDto::class, 'outgoing_request', ['execution_type', 'execution_name']],
        [ExceptionEventDto::class, 'exception', ['frames', 'execution_type', 'execution_name']],
        [CacheEventDto::class, 'cache_event', ['execution_type', 'execution_name']],
        [QueuedJobEventDto::class, 'queued_job', ['execution_type', 'execution_name']],
        [JobAttemptEventDto::class, 'job_attempt', ['attempt', 'server', 'execution_type', 'execution_name']],
        [CommandEventDto::class, 'command', ['server']],
        [ScheduledTaskEventDto::class, 'scheduled_task', ['server']],
        [MailEventDto::class, 'mail', ['execution_type', 'execution_name']],
        [NotificationEventDto::class, 'notification', ['execution_type', 'execution_name']],
    ] as [$class, $type, $fields]) {
        foreach ($fields as $field) {
            yield "{$type}: {$field}" => [$class, $type, $field];
        }
    }
});

it('never refuses a record for a field that earlier releases ignored', function (string $class, string $type, string $field): void {
    $row = eventRow($class, $type);
    $absent = match ($field) {
        'execution_type', 'execution_name' => ['execution_type' => '', 'execution_name' => ''],
        'attempt' => ['attempt' => 0],
        default => [$field => ''],
    };
    $long = str_repeat('a', 5_000);
    // [what the record holds, the text it gives, the number it gives]
    $values = [
        [null, null, null],
        [true, null, null],
        [['marker'], null, null],
        [['a' => 'marker'], null, null],
        ['abc', 'abc', null],
        [-1, '-1', 0],
        [1e30, '1.0E+30', 4_294_967_295],
        ['3', '3', 3],
        [$long, $long, null],
        // The last character begins within the limit and ends after it.
        [str_repeat('a', 254).'é', str_repeat('a', 254).'é', null],
        [str_repeat('a', 2_099).'é', str_repeat('a', 2_099).'é', null],
    ];

    expect($row)->toHaveKeys(array_keys($absent))
        ->and(eventRow($class, $type, without: $field))->toBe([...$row, ...$absent]);

    foreach ($values as [$value, $text, $number]) {
        $expected = match ($field) {
            'server' => $text === null ? $absent : ['server' => mb_strcut($text, 0, 255)],
            'execution_name' => $text === null ? $absent : ['execution_name' => mb_strcut($text, 0, 2_100)],
            'attempt' => ['attempt' => $number ?? 0],
            default => $absent,
        };
        $stored = eventRow($class, $type, [$field => $value]);

        expect($stored)->toBe([...$row, ...$expected])
            ->and(json_encode($stored, JSON_THROW_ON_ERROR))->toBeString();
    }
})->with('later fields');

it('tells a request without a route from an event of which it is not known what ran it', function (): void {
    expect(eventRow(QueryEventDto::class, 'query', ['execution_name' => '']))
        ->toMatchArray(['execution_type' => 'request', 'execution_name' => '']);
});

/** The frames of an exception as they are stored. */
function storedFrames(mixed $frames): string
{
    return eventRow(ExceptionEventDto::class, 'exception', ['frames' => $frames])['frames'];
}

/**
 * A list of 50 frames with slashes and letters of several bytes, which takes exactly these bytes as the beacon encodes it.
 */
function framesOfBytes(int $bytes): array
{
    $frame = ['file' => 'app/Größe/', 'line' => 12, 'class' => 'App\\Größe', 'function' => 'größer'];
    $encode = fn (array $frames): string => json_encode($frames, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $frames = array_fill(0, 50, $frame);

    foreach ($frames as $index => $frame) {
        $missing = $bytes - strlen($encode($frames));
        $frames[$index]['file'] .= str_repeat('x', min($missing, 1_024 - strlen($frame['file'])));
        $missing = $bytes - strlen($encode($frames));
        $frames[$index]['class'] .= str_repeat('y', min($missing, 512 - strlen($frame['class'])));
    }

    expect(strlen($encode($frames)))->toBe($bytes);

    return $frames;
}

it('keeps the four fields of a frame and nothing else', function (): void {
    $frame = ['file' => 'app/Größe.php', 'line' => 12, 'class' => 'App\\Größe', 'function' => '{closure}'];

    expect(storedFrames([['args' => ['marker'], ...$frame, 'object' => 'marker'], array_reverse($frame)]))
        ->toBe('['.implode(',', array_fill(0, 2, '{"file":"app/Größe.php","line":12,"class":"App\\\\Größe","function":"{closure}"}')).']');
});

it('fits each field of a frame', function (): void {
    [$fitted, $negative] = json_decode(storedFrames([
        ['file' => str_repeat('a', 1_023).'é', 'line' => PHP_INT_MAX, 'class' => str_repeat('b', 5_000), 'function' => str_repeat('c', 5_000)],
        ['file' => '', 'line' => -1, 'class' => '', 'function' => ''],
    ]), true, flags: JSON_THROW_ON_ERROR);

    expect($fitted)->toBe([
        'file' => str_repeat('a', 1_023), 'line' => 4_294_967_295, 'class' => str_repeat('b', 512), 'function' => str_repeat('c', 255),
    ])
        ->and($negative)->toBe(['file' => '', 'line' => 0, 'class' => '', 'function' => '']);
});

it('leaves out what is no frame', function (): void {
    $frame = ['file' => 'a.php', 'line' => 1, 'class' => '', 'function' => ''];

    expect(storedFrames(['marker', null, 5, ['marker'], [], $frame]))->toBe(json_encode([$frame]))
        ->and(storedFrames(['marker', [], null]))->toBe('')
        ->and(storedFrames([]))->toBe('')
        // One object instead of a list of them.
        ->and(storedFrames($frame))->toBe('');

    foreach (array_keys($frame) as $field) {
        // Without one of its fields, or with something else in it.
        expect(storedFrames([array_diff_key($frame, [$field => true]), $frame]))->toBe(json_encode([$frame]));

        foreach ([null, true, 1.5, ['marker'], $field === 'line' ? '1' : 1] as $value) {
            expect(storedFrames([[...$frame, $field => $value], $frame]))->toBe(json_encode([$frame]));
        }
    }
});

it('never stores a longer list of frames than the record holds', function (string $frame, int $kept): void {
    // As short as JSON can be, and not as PHP would encode it.
    $list = '['.implode(',', array_fill(0, 50, $frame)).']';
    $stored = storedFrames(json_decode($list, true, flags: JSON_THROW_ON_ERROR));

    expect(strlen($stored))->toBeLessThanOrEqual(strlen($list))
        ->and($stored === '' ? 0 : count(json_decode($stored, true, flags: JSON_THROW_ON_ERROR)))->toBe($kept);
})->with([
    'an empty name' => ['{"":0}', 0],
    'an empty object' => ['{}', 0],
    'one field' => ['{"line":1}', 0],
    'numbers that are longer in full' => ['{"file":1e13,"line":1e9,"class":1e13,"function":1e13}', 0],
    'a number for a text' => ['{"file":0,"line":0,"class":0,"function":0}', 0],
    'the shortest frame' => ['{"file":"","line":0,"class":"","function":""}', 50],
    'separators of lines' => ['{"file":"'.str_repeat("\u{2028}", 9).'","line":1,"class":"'.str_repeat("\u{2029}", 9).'","function":""}', 50],
    'what JSON must escape' => ['{"file":"\\\\\\"\n\u0001/é","line":4294967296,"class":"\u00e9","function":"\/"}', 50],
]);

it('keeps at most 50 frames, from the place where the exception was thrown', function (): void {
    $frames = array_map(fn (int $line): array => ['file' => 'a.php', 'line' => $line, 'class' => '', 'function' => 'b'], range(1, 51));

    expect(array_column(json_decode(storedFrames($frames), true), 'line'))->toBe(range(1, 50));
});

it('cuts long frames after a whole one', function (): void {
    $long = ['file' => str_repeat('a', 1_024), 'line' => 1, 'class' => str_repeat('b', 512), 'function' => str_repeat('c', 255)];
    $stored = storedFrames(array_fill(0, 49, $long));
    $kept = json_decode($stored, true, flags: JSON_THROW_ON_ERROR);

    expect(strlen($stored))->toBeLessThanOrEqual(65_536)
        ->and(strlen($stored) + strlen(json_encode($long)) + 1)->toBeGreaterThan(65_536)
        ->and($kept)->toBe(array_fill(0, count($kept), $long));
});

it('keeps the longest stack that the beacon writes whole', function (): void {
    $frames = framesOfBytes(65_536);

    expect(json_decode(storedFrames($frames), true))->toBe($frames)
        ->and(json_decode(storedFrames(framesOfBytes(65_537)), true))->toHaveCount(49);
});
