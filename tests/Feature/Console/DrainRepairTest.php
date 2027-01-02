<?php

declare(strict_types=1);

use App\Actions\Ingest\ApplyRetentionAction;
use App\Actions\Ingest\RepairBatchAction;
use App\DTOs\Ingest\RepairPausesDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Spool\Spool;
use ClickHouseDB\Exception\DatabaseException;
use ClickHouseDB\Exception\QueryException;
use Illuminate\Console\Signals;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

beforeEach(function (): void {
    app(ApplyRetentionAction::class)();

    // Asking without a pause whether a deletion has ended would use up the ports of this machine.
    app()->instance(RepairPausesDto::class, new RepairPausesDto(betweenAnswers: 0, whileDeleting: [0.02]));

    // Of a batch that is sealed here, the drainer does not know what was sent.
    $this->seal = fn (): string => app(Spool::class)->seal(app(Spool::class)->waiting());

    // As an attempt does of which everything arrived.
    $this->storeTables = function (string $sealed, string ...$tables): void {
        foreach ($tables as $table) {
            app(ClickHouse::class)->insert($table, $this->batchRows($sealed, $table), basename($sealed).":{$table}");
        }
    };

    $this->drainOnce = fn () => $this->artisan('laradar:drain --once')->assertSuccessful();

    // Runs until no batch waits, or for an hour.
    $this->drainUntilEmpty = function (): void {
        Sleep::fake(syncWithCarbon: true);
        Sleep::whenFakingSleep(function (): void {
            usleep(10_000);

            if ([...$this->spoolFiles('incoming'), ...$this->spoolFiles('sealed')] === []) {
                $this->travel(1)->hours();
            }
        });
        $this->artisan('laradar:drain')->assertSuccessful();
    };

    $this->waitForDeletions = function (): void {
        $giveUpAt = microtime(true) + 20;

        while ($this->clickHouseRows(
            "SELECT 1 FROM system.mutations WHERE database = currentDatabase() AND table = 'event_rollups' AND NOT is_done",
        ) !== [] && microtime(true) < $giveUpAt) {
            usleep(5_000);
        }
    };

    $this->figures = fn (int $rows, int $duration): array => [
        'rows' => $rows, 'duration' => $duration, 'summarised_rows' => $rows, 'summarised_duration' => $duration,
        'received' => $rows, 'receipts' => 1,
    ];

    $this->logged = [];
    Log::listen(function ($message): void {
        $this->logged[] = $message;
    });
});

it('stores a batch whose token ClickHouse knows without its rows', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    [$environmentUuid] = $this->acceptBatch(gzencode($record(0, 1)."\n".$record(1, 10)."\n".$record(1, 100)));
    $sealed = ($this->seal)();
    $this->rememberToken($sealed, $table);

    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toBe([
        'rows' => 3, 'duration' => 111, 'summarised_rows' => 3, 'summarised_duration' => 111, 'received' => 3, 'receipts' => 1,
    ])
        ->and([...$this->spoolFiles('*'), ...$this->spoolFiles('quarantine/records')])->toBe([])
        ->and($this->logged)->toBe([]);
})->with('recorded events');

it('counts a batch again whose events are stored without their summary', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    [$environmentUuid] = $this->acceptBatch(gzencode($record(0, 1)."\n".$record(1, 10)));
    $sealed = ($this->seal)();
    ($this->storeTables)($sealed, $table);
    $this->loseSummary($environmentUuid);

    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toBe([
        'rows' => 2, 'duration' => 11, 'summarised_rows' => 2, 'summarised_duration' => 11, 'received' => 2, 'receipts' => 1,
    ])->and($this->spoolFiles('*'))->toBe([]);
})->with('recorded events');

it('stores and counts a batch once whose token ClickHouse has forgotten', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    [$environmentUuid] = $this->acceptBatch(gzencode($record(0, 1)."\n".$record(1, 10)));
    $sealed = ($this->seal)();
    ($this->storeTables)($sealed, $table, 'ingest_receipts');
    $this->forgetTokens($table, 'event_rollups', 'ingest_receipts');

    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toBe([
        'rows' => 2, 'duration' => 11, 'summarised_rows' => 2, 'summarised_duration' => 11, 'received' => 2, 'receipts' => 1,
    ])->and($this->spoolFiles('*'))->toBe([]);
})->with('recorded events');

it('sends only the days that are absent', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", [$record(0, 1), $record(1, 10), $record(2, 100)])));
    $sealed = ($this->seal)();
    $rows = $this->batchRows($sealed, $table);
    app(ClickHouse::class)->insert($table, [$rows[1]], basename($sealed).":{$table}");
    $this->rememberToken($sealed, $table, [substr($rows[0]['timestamp'], 0, 10), substr($rows[2]['timestamp'], 0, 10)]);
    // Or a day that is sent again would be recognised.
    $this->loseSummary($environmentUuid);
    $client = $this->watchClickHouse();

    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toBe(($this->figures)(3, 111))
        ->and($client->tokens($table))->toBe([$table, "{$table}:2"]);
})->with('recorded events with and without a duration');

it('deletes nothing for good when it is cut between the deletion and the rebuild', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    [$environmentUuid] = $this->acceptBatch(gzencode($record(0, 1)."\n".$record(1, 10)));
    ($this->storeTables)(($this->seal)(), $table);
    $client = $this->watchClickHouse(afterStatement: function () use (&$client): void {
        if (array_last($client->changes()) === 'delete') {
            throw new RuntimeException('Cut.');
        }
    });

    $this->artisan('laradar:drain --once')->assertFailed();

    $giveUpAt = microtime(true) + 20;

    while (app(ClickHouse::class)->unfinishedStatements() !== [] && microtime(true) < $giveUpAt) {
        usleep(5_000);
    }

    expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toMatchArray(['rows' => 2, 'summarised_rows' => 0])
        ->and(preg_grep('/\.stored$/', $this->spoolFiles('sealed/*')))->toBe([]);

    app()->forgetInstance(ClickHouse::class);
    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toBe(($this->figures)(2, 11));
})->with('recorded events with and without a duration');

it('takes the next token for as long as ClickHouse knows one without its rows, and repeats one that failed', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    $sealed = ($this->seal)();

    foreach (range(1, 5) as $number) {
        $this->rememberToken($sealed, 'request_events', number: $number);
    }

    $hasFailed = false;
    $client = $this->watchClickHouse(function (string $sql) use (&$hasFailed): ?string {
        if (! $hasFailed && str_contains($sql, ":request_events:6'")) {
            $hasFailed = true;

            throw DatabaseException::fromClickHouse('Failed.', 1000, 'POCO_EXCEPTION');
        }

        return null;
    });

    ($this->drainUntilEmpty)();

    expect($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7))
        ->and($client->tokens('request_events'))->toBe([
            'request_events', 'request_events:2', 'request_events:3', 'request_events:4', 'request_events:5', 'request_events:6',
            // The second attempt.
            'request_events:6',
        ]);
});

it('replays a batch exactly once of which each table was left in another state', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", [
        eventRecord('request', ['user' => '']), eventRecord('query'), eventRecord('cache_event'), eventRecord('log'), eventRecord('user'),
    ])));
    $sealed = ($this->seal)();
    ($this->storeTables)($sealed, 'request_events', 'query_events');
    app(Spool::class)->markStored($sealed, 'request_events');
    $this->rememberToken($sealed, 'cache_events');
    $this->forgetTokens('query_events', 'event_rollups');
    app(Spool::class)->quarantine($sealed);

    $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
    ($this->drainOnce)();

    expect($this->everythingStored($environmentUuid))->toBe([
        'rows' => ['cache_events' => 1, 'log_events' => 1, 'query_events' => 1, 'request_events' => 1, 'user_details' => 1],
        'summarised' => ['cache_event' => 1, 'log' => 1, 'query' => 1, 'request' => 1],
        'received' => 5,
        'receipts' => 1,
    ])->and($this->spoolFiles('*'))->toBe([]);
});

it('does not store the rows of one environment again because those of another were deleted', function (): void {
    [$deleted] = $this->acceptBatch(gzencode(requestRecord(['duration' => 1])));
    [$kept] = $this->acceptBatch(gzencode(requestRecord(['duration' => 10])));
    ($this->storeTables)(($this->seal)(), 'request_events');
    $clickHouse = app(ClickHouse::class);
    $clickHouse->deleteEnvironments('request_events', [$deleted]);
    $clickHouse->deleteEnvironments('event_rollups', [$deleted]);
    $giveUpAt = microtime(true) + 20;

    while ($this->storedFigures([$deleted]) !== array_fill_keys(array_keys(($this->figures)(0, 0)), 0) && microtime(true) < $giveUpAt) {
        usleep(5_000);
    }

    expect($this->storedFigures([$deleted]))->toMatchArray(['rows' => 0, 'summarised_rows' => 0]);

    ($this->drainOnce)();

    expect($this->storedFigures([$kept]))->toBe(($this->figures)(1, 10))
        // Nobody can reach them, and they expire.
        ->and($this->storedFigures([$deleted]))->toBe(($this->figures)(1, 1));
});

it('does not take the equal records of one environment for the events of another', function (): void {
    $equal = gzencode(requestRecord(['duration' => 1]));
    [$always] = $this->acceptBatch($equal);
    ($this->drainOnce)();
    $this->acceptBatch($equal, $always);
    [$other] = $this->acceptBatch(gzencode(requestRecord(['duration' => 10])."\n".requestRecord(['duration' => 100])));
    $this->rememberToken(($this->seal)(), 'request_events');

    ($this->drainOnce)();

    expect($this->storedFigures([$other]))->toBe(($this->figures)(2, 110));
});

it('counts records that are equal within a batch', function (): void {
    $equal = requestRecord(['duration' => 5]);
    [$environmentUuid] = $this->acceptBatch(gzencode("{$equal}\n{$equal}\n{$equal}"));
    $sealed = ($this->seal)();
    // Another batch holds one of them.
    app(ClickHouse::class)->insert('request_events', array_slice($this->batchRows($sealed, 'request_events'), 0, 1), Str::uuid7().':request_events');

    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid]))->toMatchArray(['rows' => 4, 'summarised_rows' => 4, 'received' => 3]);
});

it('sends, deletes and marks nothing while an earlier statement is running', function (string $sql, string $queryId, bool $isStored): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    $sealed = ($this->seal)();

    if ($isStored) {
        ($this->storeTables)($sealed, 'request_events', 'ingest_receipts');
    }

    $queryId .= Str::uuid7();
    $files = $this->spoolFiles('sealed/*');
    $running = $this->beginInsert($sql, $queryId);
    $client = $this->watchClickHouse();

    try {
        $this->artisan('laradar:drain --once')->assertFailed();
    } finally {
        $this->breakOffInsert($running, $queryId);
    }

    expect($client->changes())->toBe([])
        ->and($this->spoolFiles('sealed/*'))->toBe($files)
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0]->message)->toStartWith('ClickHouse still works on an earlier statement, or on a deletion')
        ->and($this->logged[0]->context)->toMatchArray(['drain_batch' => basename($sealed), 'query_id' => $queryId])
        ->and($this->logged[0]->context['elapsed'])->toBeFloat();

    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7));
})->with([
    'of this release' => ["INSERT INTO FUNCTION null('text String')", 'laradar-drain:'],
    'of an older one' => ["INSERT INTO FUNCTION null('text String') SETTINGS insert_deduplication_token = 'a'", ''],
])->with(['with the rows absent' => false, 'with every row there' => true]);

it('looks again after a statement that is gone when it asks once more', function (?int $question, string $until, int $questions): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    ($this->seal)();
    $shownAt = null;
    $goneOnAt = null;
    // It can be the last one of a drainer that was killed. Only one answer shows it here.
    $client = $this->watchClickHouse(function (string $sql) use ($question, $until, &$client, &$shownAt, &$goneOnAt): ?string {
        if ($shownAt !== null && str_contains($sql, $until)) {
            $goneOnAt ??= $client->questions();
        }

        $isNow = $question === null ? array_last($client->changes()) === 'delete' : $client->questions() === $question;

        if ($shownAt !== null || ! $isNow || ! str_contains($sql, 'FROM system.processes')) {
            return null;
        }

        $shownAt = $client->questions();
        // Or it would be asked about that as well.
        ($this->waitForDeletions)();

        return "SELECT 'laradar-drain:ended' AS query_id, 0.0 AS seconds";
    });

    ($this->drainOnce)();

    expect($this->logged)->toBe([])
        ->and($goneOnAt - $shownAt)->toBe($questions)
        ->and($client->changes())->toBe([
            'request_events', 'delete', 'rebuild request', 'rebuild user', 'rebuild user', 'ingest_receipts',
        ])
        ->and($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7))
        ->and($this->spoolFiles('*'))->toBe([]);
})->with([
    // Once more, and then two answers in a row that nothing is running.
    'at the first of the two answers' => [2, 'found_execution', 3],
    'at the second' => [3, 'found_execution', 3],
    // And one about the deletion, which is not sent again.
    'after the deletion' => [null, 'INSERT INTO event_rollups', 4],
]);

it('does not wait for its own statements that ClickHouse has answered and still lists', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(eventRecord('request', ['duration' => 7])."\n".eventRecord('query')));
    ($this->seal)();
    $client = $this->watchClickHouse(function (string $sql) use (&$client): ?string {
        $ids = array_filter(array_column($client->sent, 'query_id'));

        return $ids !== [] && str_contains($sql, 'FROM system.processes')
            ? "SELECT arrayJoin(['".implode("', '", $ids)."']) AS query_id, 0.0 AS seconds"
            : null;
    });

    ($this->drainOnce)();

    expect($this->logged)->toBe([])
        ->and($client->changes())->toBe([
            'request_events', 'query_events', 'delete', 'rebuild request', 'rebuild user', 'rebuild query', 'rebuild user', 'ingest_receipts',
        ])
        ->and($this->everythingStored($environmentUuid))->toBe([
            'rows' => ['query_events' => 1, 'request_events' => 1],
            'summarised' => ['query' => 1, 'request' => 1, 'user' => 1],
            'received' => 2,
            'receipts' => 1,
        ]);
});

it('remembers an answered statement only while it is listed, and only of the last drain batch', function (): void {
    $listed = [];
    $client = $this->watchClickHouse(function (string $sql) use (&$listed): ?string {
        return str_contains($sql, 'FROM system.processes')
            ? "SELECT arrayJoin(['".implode("', '", $listed)."']) AS query_id, 0.0 AS seconds WHERE query_id != ''"
            : null;
    });
    $clickHouse = app(ClickHouse::class);
    $send = function (string $drainBatch) use ($clickHouse, $client): string {
        $clickHouse->insert('ingest_receipts', [[
            'environment_uuid' => (string) Str::uuid(), 'batch_id' => (string) Str::uuid7(), 'event_count' => 0,
            'received_at' => now()->format('Y-m-d H:i:s.v'),
        ]], "{$drainBatch}:ingest_receipts", $drainBatch);

        return array_last($client->sent)['query_id'];
    };
    $unfinished = function (string ...$ids) use ($clickHouse, &$listed): array {
        $listed = $ids;

        return array_column($clickHouse->unfinishedStatements(), 'query_id');
    };
    [$first, $second] = [(string) Str::uuid7(), (string) Str::uuid7()];

    $one = $send($first);
    $two = $send($first);

    expect($unfinished($one, $two))->toBe([])
        // The other is not listed this time, so it is forgotten.
        ->and($unfinished($two))->toBe([])
        ->and($unfinished($one, $two))->toBe([$one])
        ->and($unfinished(''))->toBe([])
        ->and($unfinished($two))->toBe([$two]);

    $three = $send($first);
    $four = $send($second);

    expect($unfinished($three, $four))->toBe([$three]);
});

it('makes the summary again after its last statement only if a statement of somebody else came to light', function (bool $isOwn): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    ($this->seal)();
    $isShown = false;
    $client = $this->watchClickHouse(function (string $sql) use ($isOwn, &$client, &$isShown): ?string {
        // The third is the last: requests, and users from requests and from exceptions.
        if ($isShown || count(preg_grep('/^rebuild /', $client->changes())) < 3 || ! str_contains($sql, 'FROM system.processes')) {
            return null;
        }

        $isShown = true;
        $id = $isOwn ? array_last(array_filter(array_column($client->sent, 'query_id'))) : 'laradar-drain:late';

        return "SELECT '{$id}' AS query_id, 0.0 AS seconds";
    });

    ($this->drainOnce)();

    $repaired = ['delete', 'rebuild request', 'rebuild user', 'rebuild user'];

    expect($isShown)->toBeTrue()
        ->and($client->changes())->toBe(['request_events', ...$repaired, ...($isOwn ? [] : $repaired), 'ingest_receipts'])
        ->and($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7));
})->with(['its own' => true, 'of somebody else' => false]);

it('waits for its own statement that did not answer, or with an error', function (string $statement, Throwable $error): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    ($this->seal)();
    $failed = null;
    $client = $this->watchClickHouse(function (string $sql) use ($statement, $error, &$client, &$failed): ?string {
        if ($failed === null && str_starts_with($sql, $statement)) {
            $failed = array_last($client->sent)['query_id'];

            throw $error;
        }

        return $failed !== null && str_contains($sql, 'FROM system.processes')
            ? "SELECT '{$failed}' AS query_id, 0.0 AS seconds"
            : null;
    });

    $this->artisan('laradar:drain --once')->assertFailed();
    $changes = $client->changes();
    $this->artisan('laradar:drain --once')->assertFailed();

    expect($client->changes())->toBe($changes)
        ->and($this->logged)->toHaveCount(2)
        ->and($this->logged[1]->message)->toStartWith('ClickHouse still works on an earlier statement')
        ->and($this->logged[1]->context['query_id'])->toBe($failed);

    $client->before = null;
    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7));
})->with([
    'an insert' => ['INSERT INTO request_events', fn () => new QueryException('Timeout.', CURLE_OPERATION_TIMEDOUT)],
    'a deletion' => ['DELETE', fn () => DatabaseException::fromClickHouse('Failed.', 1000, 'POCO_EXCEPTION')],
    'a rebuild' => ['INSERT INTO event_rollups', fn () => DatabaseException::fromClickHouse('Failed.', 1000, 'POCO_EXCEPTION')],
]);

it('waits for a statement that is still there when it asks again', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    ($this->seal)();
    $running = $this->beginInsert("INSERT INTO FUNCTION null('text String')", 'laradar-drain:running');
    $client = $this->watchClickHouse();
    $waits = [];
    $during = null;
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(function ($duration) use ($client, &$running, &$waits, &$during): void {
        $waits[] = $duration->totalSeconds;

        if (count($waits) === 4) {
            $during = $client->changes();
            $this->breakOffInsert($running, 'laradar-drain:running');
            $running = null;
        }

        usleep(10_000);

        if ($this->spoolFiles('sealed') === []) {
            $this->travel(1)->hours();
        }
    });

    try {
        $this->artisan('laradar:drain')->assertSuccessful();
    } finally {
        if ($running !== null) {
            $this->breakOffInsert($running, 'laradar-drain:running');
        }
    }

    expect(array_slice($waits, 0, 4))->toEqual([0.05, 5, 0.05, 5])
        ->and($during)->toBe([])
        ->and($this->logged)->toHaveCount(2)
        ->and($this->logged[0]->context['query_id'])->toBe('laradar-drain:running')
        ->and($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7));
});

it('notices a statement that comes to light only after it has looked', function (bool $isStored): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    $sealed = ($this->seal)();

    if ($isStored) {
        ($this->storeTables)($sealed, 'request_events');
    }

    $running = null;
    $client = $this->watchClickHouse(function (string $sql) use (&$running): ?string {
        if (str_contains($sql, 'found_execution')) {
            $running ??= $this->beginInsert("INSERT INTO FUNCTION null('text String')", 'laradar-drain:late');
        }

        return null;
    });

    try {
        $this->artisan('laradar:drain --once')->assertFailed();
    } finally {
        $this->breakOffInsert($running, 'laradar-drain:late');
    }

    expect($client->changes())->toBe([])
        ->and($this->logged[0]->context['query_id'])->toBe('laradar-drain:late');

    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7));
})->with(['with the rows absent' => false, 'with every row there' => true]);

it('marks nothing when a statement comes to light only after its own last one', function (string $last, int $number, array $markers): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    ($this->seal)();
    $running = null;
    $count = 0;
    $this->watchClickHouse(function (string $sql) use ($last, $number, &$count, &$running): ?string {
        if (str_starts_with($sql, $last) && ++$count === $number) {
            $running = $this->beginInsert("INSERT INTO FUNCTION null('text String')", 'laradar-drain:last');
        }

        return null;
    });

    try {
        $this->artisan('laradar:drain --once')->assertFailed();
    } finally {
        $this->breakOffInsert($running, 'laradar-drain:last');
    }

    expect(array_values(preg_grep('/\.stored$/', $this->spoolFiles('sealed/*'))))->toBe($markers)
        ->and($this->spoolFiles('sealed'))->toHaveCount(1)
        ->and($this->logged[0]->context['query_id'])->toBe('laradar-drain:last');

    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7))
        ->and($this->spoolFiles('*'))->toBe([]);
})->with([
    // A request has two views.
    'the last rebuild' => ['INSERT INTO event_rollups', 2, []],
    'the receipts' => ['INSERT INTO ingest_receipts', 1, ['request_events.stored']],
]);

it('does not wait for the insert of somebody else', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    ($this->seal)();
    $running = $this->beginInsert("INSERT INTO FUNCTION null('text String')", 'somebody-else');

    try {
        ($this->drainOnce)();
    } finally {
        $this->breakOffInsert($running, 'somebody-else');
    }

    expect($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7));
});

it('is not disturbed by the insert of the first attempt when that arrives after the repair', function (string $table, string $source, bool $hasDuration, Closure $record): void {
    [$environmentUuid] = $this->acceptBatch(gzencode($record(0, 1)."\n".$record(1, 10)));
    $sealed = ($this->seal)();
    $rows = $this->batchRows($sealed, $table);

    ($this->drainOnce)();
    app(ClickHouse::class)->insert($table, $rows, basename($sealed).":{$table}");

    expect($this->storedFigures([$environmentUuid], $table, $source, $hasDuration))->toBe(($this->figures)(2, 11));
})->with('recorded events with and without a duration');

describe('while ClickHouse deletes from the summary', function (): void {
    beforeEach(function (): void {
        app()->instance(RepairPausesDto::class, new RepairPausesDto);
        [$this->environmentUuid] = $this->acceptBatch(gzencode(eventRecord('request', ['duration' => 7])));
        ($this->storeTables)(($this->seal)(), 'request_events');
        $this->client = $this->watchClickHouse();
        $this->rebuilt = ['rebuild request', 'rebuild user', 'rebuild user', 'ingest_receipts'];

        $this->deletions = fn (string $change) => app(ClickHouse::class)->statement("SYSTEM {$change} MERGES event_rollups");
        ($this->deletions)('STOP');

        // Calls the closure of a wait by its number, and ends the run once the spool is empty.
        $this->waits = [];
        $this->atWait = function (array $actions): void {
            Sleep::fake(syncWithCarbon: true);
            Sleep::whenFakingSleep(function ($duration) use ($actions): void {
                $this->waits[] = $duration->totalSeconds;
                ($actions[count($this->waits)] ?? fn () => usleep(10_000))();

                if ($this->spoolFiles('*') === []) {
                    $this->travel(1)->hours();
                }
            });
        };
    });

    afterEach(function (): void {
        ($this->deletions)('START');
    });

    it('sends one deletion, and nothing else until it has ended', function (string $command): void {
        $during = null;
        ($this->atWait)([10 => function () use (&$during): void {
            $during = [$this->client->changes(), count($this->spoolFiles('sealed/*'))];
            ($this->deletions)('START');
        }]);

        $this->artisan($command)->assertSuccessful();

        expect(array_slice($this->waits, 0, 10))->toEqual([3, 0.1, 0.2, 0.5, 1, 2, 5, 5, 5, 5])
            ->and($during)->toBe([['delete'], 1])
            ->and($this->client->changes())->toBe(['delete', ...$this->rebuilt])
            ->and($this->logged[0]->level)->toBe('warning')
            ->and($this->logged[0]->context)->toHaveKeys(['drain_batch', 'mutation', 'table', 'elapsed', 'error'])
            ->and($this->logged[0]->context['mutation'])->toStartWith('mutation_')
            ->and($this->storedFigures([$this->environmentUuid]))->toBe(($this->figures)(1, 7));
    })->with(['laradar:drain', 'laradar:drain --once']);

    it('waits for the deletion alone when its statement is gone at the second look', function (): void {
        $isShown = false;
        $this->client->before = function (string $sql) use (&$isShown): ?string {
            if ($isShown || ! str_contains($sql, 'FROM system.processes') || array_last($this->client->changes()) !== 'delete') {
                return null;
            }

            $isShown = true;

            return "SELECT 'laradar-drain:ended' AS query_id, 0.0 AS seconds";
        };
        ($this->atWait)([5 => function (): void {
            ($this->deletions)('START');
            ($this->waitForDeletions)();
        }]);

        $this->artisan('laradar:drain --once')->assertSuccessful();

        // The last one is between two new answers that nothing is running.
        expect($this->waits)->toEqual([3, 0.05, 0.1, 0.2, 0.5, 3])
            ->and($this->logged)->toBe([])
            ->and($this->client->changes())->toBe(['delete', ...$this->rebuilt])
            ->and($this->storedFigures([$this->environmentUuid]))->toBe(($this->figures)(1, 7));
    });

    it('deletes again after a restart, and counts once', function (): void {
        ($this->atWait)([5 => fn () => $this->travel(1)->hours()]);

        $this->artisan('laradar:drain')->assertSuccessful();

        expect($this->client->changes())->toBe(['delete'])
            ->and($this->spoolFiles('sealed'))->toHaveCount(1);

        ($this->deletions)('START');
        ($this->drainOnce)();

        expect($this->client->changes())->toBe(['delete', 'delete', ...$this->rebuilt])
            ->and($this->storedFigures([$this->environmentUuid]))->toBe(($this->figures)(1, 7));
    });

    it('deletes again after any error meanwhile, and counts once', function (): void {
        $hasFailed = false;
        ($this->atWait)([5 => function () use (&$hasFailed): void {
            $this->client->before = function (string $sql) use (&$hasFailed): ?string {
                // What is asked once a minute, and not by the repair.
                if (! $hasFailed && str_contains($sql, 'FROM system.tables') && str_contains($sql, 'name IN')) {
                    $hasFailed = true;

                    throw new QueryException('No connection.', CURLE_COULDNT_CONNECT);
                }

                return null;
            };
            ($this->deletions)('START');
            $this->travel(1)->minutes();
        }]);

        $this->artisan('laradar:drain')->assertSuccessful();

        expect($hasFailed)->toBeTrue()
            ->and($this->client->changes())->toBe(['delete', 'delete', ...$this->rebuilt])
            ->and($this->storedFigures([$this->environmentUuid]))->toBe(($this->figures)(1, 7));
    });

    it('waits for the deletion of an environment too', function (): void {
        app(ClickHouse::class)->deleteEnvironments('event_rollups', [(string) Str::uuid()]);
        $this->client->sent = [];
        $during = null;
        ($this->atWait)([10 => function () use (&$during): void {
            $during = [$this->client->changes(), preg_grep('/\.stored$/', $this->spoolFiles('sealed/*'))];
            ($this->deletions)('START');
        }]);

        $this->artisan('laradar:drain')->assertSuccessful();

        expect($during)->toBe([[], []])
            ->and($this->client->changes())->toBe(['delete', ...$this->rebuilt])
            ->and($this->logged[0]->message)->toContain('or on a deletion from the summary')
            ->and($this->logged[0]->context)->toHaveKeys(['drain_batch', 'mutation', 'table', 'elapsed', 'error'])
            ->and($this->storedFigures([$this->environmentUuid]))->toBe(($this->figures)(1, 7));
    });

    it('obeys a signal while it waits', function (int $wait, array $expected): void {
        // While tests run, Laravel would not listen to signals.
        Signals::resolveAvailabilityUsing(fn (): bool => true);
        ($this->atWait)([$wait => fn () => posix_kill(posix_getpid(), SIGTERM)]);
        // The drainer also calls the handler it finds, and that of Pest ends the run.
        $handler = pcntl_signal_get_handler(SIGTERM);
        pcntl_signal(SIGTERM, SIG_DFL);

        try {
            $this->artisan('laradar:drain')->assertSuccessful();
        } finally {
            pcntl_signal(SIGTERM, $handler);
        }

        expect($this->waits)->toHaveCount($wait)
            ->and($this->client->changes())->toBe($expected);

        ($this->deletions)('START');
        ($this->drainOnce)();

        expect($this->storedFigures([$this->environmentUuid]))->toBe(($this->figures)(1, 7));
    })->with(['between the two questions' => [1, []], 'for the deletion' => [4, ['delete']]]);

    it('deletes again when somebody has ended the deletion, and counts once', function (): void {
        ($this->atWait)([
            5 => fn () => app(ClickHouse::class)->statement("KILL MUTATION WHERE database = currentDatabase() AND table = 'event_rollups' SYNC"),
            9 => fn () => ($this->deletions)('START'),
        ]);

        $this->artisan('laradar:drain')->assertSuccessful();

        expect($this->client->changes())->toBe(['delete', 'delete', ...$this->rebuilt])
            ->and($this->storedFigures([$this->environmentUuid]))->toBe(($this->figures)(1, 7));
    });
});

it('makes the summary of a refused batch right before it goes to quarantine, and sends nothing more', function (?string $failing): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", [
        eventRecord('request'), eventRecord('query', ['trace_id' => '7']), eventRecord('log'),
    ])));
    $sealed = ($this->seal)();
    $contents = fn (string $directory): array => array_map(md5_file(...), glob($this->spoolPath("{$directory}/".basename($sealed).'/*')));
    $files = $contents('sealed');
    ($this->storeTables)($sealed, 'request_events');
    $this->loseSummary($environmentUuid);
    $this->refuseRows('query_events', "trace_id = '7'");

    $hasFailed = false;
    $client = $this->watchClickHouse(function (string $sql) use ($failing, &$hasFailed): ?string {
        if ($failing !== null && ! $hasFailed && str_starts_with($sql, $failing)) {
            $hasFailed = true;

            // A code that would quarantine the batch if the rows had been refused.
            throw DatabaseException::fromClickHouse('Failed.', 6, 'CANNOT_PARSE_TEXT');
        }

        return null;
    });

    ($this->drainUntilEmpty)();

    $rebuilt = ['rebuild request', 'rebuild user', 'rebuild query', 'rebuild user', 'rebuild log'];
    $stored = $this->everythingStored($environmentUuid);

    expect($client->changes())->toBe(match ($failing) {
        null => ['query_events', 'delete', ...$rebuilt],
        'DELETE' => ['query_events', 'delete', 'delete', ...$rebuilt],
        default => ['query_events', 'delete', 'rebuild request', 'delete', ...$rebuilt],
    })
        ->and($stored)->toBe([
            // The refusal comes from a view here, so the row itself is stored.
            'rows' => ['query_events' => 1, 'request_events' => 1],
            'summarised' => ['query' => 1, 'request' => 1, 'user' => 1],
            'received' => 0,
            'receipts' => 0,
        ])
        ->and($this->spoolFiles('quarantine'))->toBe([basename($sealed)])
        ->and($contents('quarantine'))->toBe($files)
        ->and(array_map(fn ($message): array => [$message->context['drain_batch'], $message->context['code']], $this->logged))
        ->toBe(array_fill(0, $failing === null ? 1 : 2, [basename($sealed), 6]));

    $this->acceptAllRows();
    $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
    ($this->drainOnce)();

    expect($this->everythingStored($environmentUuid))->toBe([
        'rows' => ['log_events' => 1, 'query_events' => 1, 'request_events' => 1],
        'summarised' => ['log' => 1, 'query' => 1, 'request' => 1, 'user' => 1],
        'received' => 3,
        'receipts' => 1,
    ])->and($this->spoolFiles('*'))->toBe([]);
})->with(['at once' => null, 'after a failed deletion' => 'DELETE', 'after a failed rebuild' => 'INSERT INTO event_rollups']);

it('stores the receipts that are absent, and only those', function (Closure $prepare, array $expected): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    $sealed = ($this->seal)();
    ($this->storeTables)($sealed, 'request_events');
    app(Spool::class)->markStored($sealed, 'request_events');
    $prepare->call($this, $sealed);
    $client = $this->watchClickHouse();

    ($this->drainOnce)();

    expect($client->tokens('ingest_receipts'))->toBe($expected)
        ->and($client->changes())->toBe(array_fill(0, count($expected), 'ingest_receipts'))
        ->and($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7))
        ->and($this->spoolFiles('*'))->toBe([]);
})->with([
    'lost' => [fn (string $sealed) => $this->rememberToken($sealed, 'ingest_receipts'), ['ingest_receipts', 'ingest_receipts:2']],
    'there' => [fn (string $sealed) => ($this->storeTables)($sealed, 'ingest_receipts'), []],
]);

it('does not take the receipt of a batch for that of its set-aside records', function (): void {
    [$environmentUuid, $batchId] = $this->setAsideRecords([[3, requestRecord(['duration' => 7])]]);
    app(ClickHouse::class)->insert('ingest_receipts', [[
        'environment_uuid' => $environmentUuid, 'batch_id' => $batchId, 'event_count' => 0,
        'received_at' => now()->subMinute()->format('Y-m-d H:i:s.v'),
    ]], Str::uuid7().':ingest_receipts');
    app(Spool::class)->requestReplay();
    // By a drainer that was killed then.
    app(Spool::class)->replayQuarantined();

    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid]))->toBe([...($this->figures)(1, 7), 'receipts' => 2]);
});

it('stores a receipt once that is older than ClickHouse keeps any', function (): void {
    [$environmentUuid, $batchId] = $this->acceptBatch(gzencode("\n"));
    $old = str_replace('-', '', (string) Str::uuid7(now()->subDays(95)));
    $sealed = $this->spoolPath('sealed/'.Str::of($old)->replaceMatches('/^(.{8})(.{4})(.{4})(.{4})(.{12})$/', '$1-$2-$3-$4-$5'));
    rename(($this->seal)(), $sealed);
    $client = $this->watchClickHouse();

    ($this->drainOnce)();

    expect($client->tokens('ingest_receipts'))->toBe(['ingest_receipts'])
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('stores names again that are lost', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(eventRecord('user')));
    $this->rememberToken(($this->seal)(), 'user_details');

    ($this->drainOnce)();

    expect($this->everythingStored($environmentUuid))
        ->toBe(['rows' => ['user_details' => 1], 'summarised' => [], 'received' => 1, 'receipts' => 1]);
});

it('asks nothing about a batch that it has just sealed', function (Closure $prepare): void {
    $prepare->call($this);
    $client = $this->watchClickHouse();

    ($this->drainOnce)();

    $inserts = array_values(array_filter($client->sent, fn (array $sent): bool => str_starts_with($sent['sql'], 'INSERT')));

    expect($client->changes())->toBe(['request_events', 'ingest_receipts'])
        // At the start, to see whether it may.
        ->and($client->questions())->toBe(1)
        ->and(array_filter($client->sent, fn (array $sent): bool => str_contains($sent['sql'], 'found_execution')))->toBe([])
        ->and($inserts[0]['query_id'])->toMatch('/^laradar-drain:[0-9a-f-]{36}:request_events:[0-9a-f-]{36}$/')
        ->and($inserts[1]['query_id'])->toMatch('/^laradar-drain:[0-9a-f-]{36}:ingest_receipts:[0-9a-f-]{36}$/')
        // Only these have a name.
        ->and(array_filter(array_column($client->sent, 'query_id')))->toHaveCount(2)
        ->and($this->spoolFiles('*'))->toBe([]);
})->with([
    'from waiting batches' => [fn () => $this->acceptBatch(gzencode(requestRecord()))],
    'from set-aside records' => [function (): void {
        $this->setAsideRecords([[1, requestRecord()]]);
        $this->artisan('laradar:drain --retry-quarantined')->assertSuccessful();
    }],
]);

it('deletes once for all tables of a batch, between the last insert and the first rebuild, and marks none before the last', function (): void {
    [$environmentUuid] = $this->acceptBatch(recentBatch('chunk-all-types.ndjson', 'chunk-background.ndjson'));
    ($this->seal)();
    $markers = [];
    $client = $this->watchClickHouse(afterStatement: function () use (&$client, &$markers): void {
        $markers[array_last($client->changes())] = count(preg_grep('/\.stored$/', $this->spoolFiles('sealed/*')));
    });

    ($this->drainOnce)();

    $changes = $client->changes();
    $deletions = array_keys($changes, 'delete', true);

    expect($deletions)->toBe([13])
        ->and(preg_grep('/_events$|^user_details$/', array_slice($changes, 0, 13)))->toHaveCount(13)
        ->and(preg_grep('/^rebuild /', array_slice($changes, 14, 14)))->toHaveCount(14)
        ->and(array_slice($changes, 28))->toBe(['ingest_receipts'])
        ->and(array_last($markers))->toBe(13)
        ->and(array_unique(array_slice($markers, 0, -1)))->toBe(['request_events' => 0])
        ->and($this->everythingStored($environmentUuid))->toMatchArray([
            'summarised' => [
                'cache_event' => 1, 'command' => 2, 'exception' => 2, 'job' => 4, 'log' => 3, 'mail' => 2, 'notification' => 1,
                'outgoing_request' => 2, 'query' => 1, 'request' => 1, 'scheduled_task' => 3, 'user' => 3,
            ],
            'received' => 23,
            'receipts' => 1,
        ]);
});

it('counts the events of other batches and of the other table of a source again', function (string $known, array $types, array $expected): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", array_map(fn (string $type): string => eventRecord($type), $types))));
    ($this->drainOnce)();
    $this->acceptBatch(gzencode(eventRecord($known)), $environmentUuid);
    $this->rememberToken(($this->seal)(), "{$known}_events");

    ($this->drainOnce)();

    expect($this->everythingStored($environmentUuid)['summarised'])->toBe($expected);
})->with([
    ['queued_job', ['queued_job', 'job_attempt', 'job_attempt'], ['job' => 4]],
    ['job_attempt', ['queued_job', 'job_attempt'], ['job' => 3]],
    ['request', ['request', 'exception', 'exception'], ['exception' => 2, 'request' => 2, 'user' => 4]],
    ['exception', ['request', 'exception'], ['exception' => 2, 'request' => 1, 'user' => 3]],
]);

it('counts two batches with the same figures, of which one had lost its summary', function (): void {
    // In one hour, whenever this runs.
    $at = (int) now()->subHour()->startOfHour()->getPreciseTimestamp(6);
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7, 'timestamp' => $at + 1])));
    ($this->drainOnce)();
    $this->loseSummary($environmentUuid);
    $this->acceptBatch(gzencode(requestRecord(['duration' => 7, 'timestamp' => $at + 2])), $environmentUuid);
    ($this->storeTables)(($this->seal)(), 'request_events');

    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid]))->toBe([...($this->figures)(2, 14), 'receipts' => 2]);
});

it('leaves the summary of hours that are past the retention', function (): void {
    // ClickHouse would delete the old hour by itself, so it keeps more than the drainer knows of.
    $keep = function (int $days): void {
        config(['laradar.retention_days' => $days]);
        app(ApplyRetentionAction::class)();
    };
    $this->emptyTables('request_events', 'event_rollups');
    $keep(90);

    try {
        $old = now()->subDays(40);
        [$environmentUuid] = $this->acceptBatch(gzencode(
            requestRecord(['timestamp' => (int) $old->getPreciseTimestamp(6), 'duration' => 1])."\n".requestRecord(['duration' => 10]),
        ));
        ($this->storeTables)(($this->seal)(), 'request_events');
        // Its events are gone.
        app(ClickHouse::class)->insert('event_rollups', [[
            'environment_uuid' => $environmentUuid, 'source' => 'request', 'group_hash' => md5('gone'),
            'bucket' => $old->startOfHour()->format('Y-m-d H:i:s'), 'events' => 100, 'duration_sum' => 1_000,
        ]], Str::uuid7().':event_rollups');
        app()->when(RepairBatchAction::class)->needs('$days')->give(30);

        ($this->drainOnce)();

        expect($this->storedFigures([$environmentUuid]))->toBe([
            'rows' => 2, 'duration' => 11, 'summarised_rows' => 102, 'summarised_duration' => 1_011, 'received' => 2, 'receipts' => 1,
        ]);
    } finally {
        $this->emptyTables('request_events', 'event_rollups');
        $keep(30);
    }
});

it('sends what is past the retention once', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(
        requestRecord(['timestamp' => (int) now()->subDays(40)->getPreciseTimestamp(6)])."\n".requestRecord(['duration' => 10]),
    ));
    $sealed = ($this->seal)();
    $this->rememberToken($sealed, 'request_events');
    $client = $this->watchClickHouse();

    ($this->drainOnce)();

    expect($client->tokens('request_events'))->toBe(['request_events', 'request_events:2'])
        ->and($this->storedFigures([$environmentUuid]))
        ->toBe(['rows' => 1, 'duration' => 10, 'summarised_rows' => 1, 'summarised_duration' => 10, 'received' => 2, 'receipts' => 1]);
});

it('keeps a batch whose summary cannot be made, whatever the error and however often, and then counts once', function (): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    $sealed = ($this->seal)();
    $client = $this->watchClickHouse(fn (string $sql): ?string => str_starts_with($sql, 'INSERT INTO event_rollups')
        ? throw DatabaseException::fromClickHouse('Failed.', 6, 'CANNOT_PARSE_TEXT')
        : null);

    foreach (range(1, 4) as $attempt) {
        $this->artisan('laradar:drain --once')->assertFailed();

        expect($this->spoolFiles('sealed'))->toBe([basename($sealed)])
            ->and(preg_grep('/\.stored$/', $this->spoolFiles('sealed/*')))->toBe([])
            ->and($this->spoolFiles('quarantine'))->toBe([])
            ->and($this->logged)->toHaveCount($attempt)
            ->and($this->logged[$attempt - 1]->context)->toMatchArray(['code' => 6, 'error' => 'CANNOT_PARSE_TEXT']);
    }

    expect(array_keys($client->changes(), 'rebuild request', true))->toHaveCount(4);

    $client->before = null;
    ($this->drainOnce)();

    expect($this->storedFigures([$environmentUuid]))->toBe(($this->figures)(1, 7))
        ->and($this->spoolFiles('*'))->toBe([]);
});

it('stores no second copy when it does not recognise its own rows', function (string $table, string $find, string $replace): void {
    [$environmentUuid] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    $sealed = ($this->seal)();
    $client = $this->watchClickHouse(fn (string $sql): string => str_replace($find, $replace, $sql));

    ($this->drainOnce)();

    expect($client->tokens($table))->toBe([$table])
        ->and($this->storedFigures([$environmentUuid]))->toMatchArray(['rows' => 1, 'summarised_rows' => 1])
        ->and($this->spoolFiles('quarantine'))->toBe([basename($sealed)])
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0]->level)->toBe('error')
        ->and($this->logged[0]->message)->toStartWith('Rows of a drain batch are not recognised')
        ->and($this->logged[0]->context)->toBe(['drain_batch' => basename($sealed), 'table' => $table, 'day' => now()->format('Y-m-d')]);
})->with([
    ['request_events', 'GROUP BY found_environment', 'AND 0 GROUP BY found_environment'],
    ['ingest_receipts', 'AND received_at =', 'AND received_at !='],
]);

it('makes the summary in twice as many statements when one was too large', function (string $type, int $code, ?string $name): void {
    $count = 12;
    // Two hours of one day, whenever this runs.
    $at = (int) now()->subDay()->startOfDay()->addHours(10)->getPreciseTimestamp(6);
    [$environmentUuid] = $this->acceptBatch(gzencode(implode("\n", array_map(fn (int $number): string => eventRecord($type, [
        'timestamp' => $at + ($number % 2) * 3_600_000_000, 'path' => "/{$number}", 'trace_id' => (string) $number, 'user' => (string) $number,
    ]), range(1, $count)))));
    ($this->seal)();
    $hasFailed = false;
    $client = $this->watchClickHouse(function (string $sql) use ($code, $name, &$hasFailed): ?string {
        if (! $hasFailed && str_starts_with($sql, 'INSERT INTO event_rollups')) {
            $hasFailed = true;

            throw $name === null ? new QueryException('Timeout.', $code) : DatabaseException::fromClickHouse('Failed.', $code, $name);
        }

        return null;
    });

    ($this->drainUntilEmpty)();

    $events = ['request' => ['request' => $count, 'user' => $count], 'log' => ['log' => $count]][$type];
    $changes = $client->changes();

    expect($this->everythingStored($environmentUuid)['summarised'])->toBe($events)
        ->and(array_keys($changes, 'delete', true))->toHaveCount(2)
        ->and(array_keys($changes, "rebuild {$type}", true))->toHaveCount(3)
        ->and($this->logged)->toHaveCount(1);
})->with(['request', 'log'])->with([
    'time' => [159, 'TIMEOUT_EXCEEDED'],
    'memory' => [241, 'MEMORY_LIMIT_EXCEEDED'],
    'no answer in time' => [CURLE_OPERATION_TIMEDOUT, null],
]);

it('stores new batches without the right to see what is running, and keeps one that failed', function (): void {
    [$suspect] = $this->acceptBatch(gzencode(requestRecord(['duration' => 1])));
    $client = $this->watchClickHouse(fn (string $sql): ?string => str_contains($sql, 'FROM system.processes')
        ? throw DatabaseException::fromClickHouse('Not enough privileges.', 497, 'ACCESS_DENIED')
        : null);

    ($this->drainOnce)();

    expect($this->storedFigures([$suspect]))->toBe(($this->figures)(1, 1))
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0]->message)->toContain('may not read system.processes or system.mutations')
        ->and($this->logged[0]->context)->toBe(['code' => 497, 'error' => 'ACCESS_DENIED']);

    [$suspect] = $this->acceptBatch(gzencode(requestRecord(['duration' => 7])));
    $sealed = ($this->seal)();
    $sent = $client->changes();

    $this->artisan('laradar:drain --once')->assertFailed();

    expect($client->changes())->toBe($sent)
        ->and($this->spoolFiles('sealed'))->toBe([basename($sealed)]);

    $client->before = null;
    ($this->drainOnce)();

    expect($this->storedFigures([$suspect]))->toBe(($this->figures)(1, 7));
});
