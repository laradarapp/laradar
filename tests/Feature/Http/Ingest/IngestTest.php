<?php

declare(strict_types=1);

use App\Actions\Environments\RotateTokenAction;
use App\Models\Environment;
use App\Models\User;
use App\Services\Spool\Spool;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    $this->environment = Environment::factory()->create();
    $this->golden = json_decode(formatFixture('ingest-request.json'), true, flags: JSON_THROW_ON_ERROR);

    // Sends the golden request. An override of null leaves that header out.
    $this->ingest = function (array $headers = [], ?string $body = null) {
        $headers = array_filter([
            'Authorization' => "Bearer {$this->environment->token}",
            'Laradar-Batch-Id' => $this->golden['batch_id'],
            'Laradar-Content-SHA256' => $this->golden['content_sha256'],
            'Content-Type' => 'application/gzip',
            ...$headers,
        ], fn (?string $value): bool => $value !== null);

        return $this->call(
            $this->golden['method'],
            $this->golden['path'],
            server: $this->transformHeadersToServerVars($headers),
            content: $body ?? formatFixture('batch.ndjson.gz'),
        );
    };

    $this->stored = fn (): array => [...$this->spoolFiles('tmp'), ...$this->spoolFiles('incoming')];
});

it('confirms a batch once it is on disk, without ClickHouse', function (): void {
    config(['laradar.clickhouse.port' => 1]);

    ($this->ingest)()->assertStatus(202);

    $name = "{$this->environment->uuid}_{$this->golden['batch_id']}.gz";

    expect(($this->stored)())->toBe([$name])
        ->and(file_get_contents($this->spoolPath("incoming/{$name}")))->toBe(formatFixture('batch.ndjson.gz'));
});

it('accepts identifiers in upper case and stores them in lower case', function (): void {
    ($this->ingest)([
        'Laradar-Batch-Id' => strtoupper($this->golden['batch_id']),
        'Laradar-Content-SHA256' => strtoupper($this->golden['content_sha256']),
    ])->assertStatus(202);

    expect(($this->stored)())->toBe(["{$this->environment->uuid}_{$this->golden['batch_id']}.gz"]);
});

it('stores the body unchanged whatever its content type', function (string $contentType, string $body): void {
    ($this->ingest)(['Content-Type' => $contentType, 'Laradar-Content-SHA256' => hash('sha256', $body)], $body)
        ->assertStatus(202);

    expect(file_get_contents($this->spoolPath('incoming/'.($this->stored)()[0])))->toBe($body);
})->with(['application/json', 'application/x-www-form-urlencoded', 'multipart/form-data; boundary=x'])
    ->with([
        'golden batch' => fn (): string => formatFixture('batch.ndjson.gz'),
        'text that looks like JSON' => '{"a": " b ", "c": ""}',
    ]);

it('refuses a bad request and keeps nothing', function (array $headers, int $status): void {
    ($this->ingest)($headers)->assertStatus($status);

    expect(($this->stored)())->toBe([]);
})->with([
    'no token' => [['Authorization' => null], 401],
    'empty token' => [['Authorization' => 'Bearer '], 401],
    'unknown token' => [['Authorization' => 'Bearer ldr_unknown'], 401],
    'no hash' => [['Laradar-Content-SHA256' => null], 400],
    'malformed hash' => [['Laradar-Content-SHA256' => 'abc'], 400],
    'wrong hash' => [['Laradar-Content-SHA256' => str_repeat('0', 64)], 422],
    'no batch id' => [['Laradar-Batch-Id' => null], 400],
    'batch id that is not a UUIDv7' => [['Laradar-Batch-Id' => '7c9e6679-7425-40de-944b-e07fc1f90ae7'], 400],
    'batch id that is a path' => [['Laradar-Batch-Id' => '../../evil'], 400],
]);

it('refuses the old token and accepts the new one on the next request after a rotation', function (): void {
    ($this->ingest)()->assertStatus(202);

    app(RotateTokenAction::class)($this->environment, User::factory()->create());

    // Sends the token that the model still holds, which is the old one.
    ($this->ingest)()->assertStatus(401);

    $this->environment->refresh();
    ($this->ingest)()->assertStatus(202);
});

it('refuses a cut-off upload, keeps nothing and accepts its retry', function (int $received): void {
    ($this->ingest)(body: substr(formatFixture('batch.ndjson.gz'), 0, $received))->assertStatus(422);

    expect(($this->stored)())->toBe([]);

    ($this->ingest)()->assertStatus(202);

    expect(($this->stored)())->toHaveCount(1);
})->with([
    'half of the body' => fn (): int => intdiv(strlen(formatFixture('batch.ndjson.gz')), 2),
    'no body' => 0,
]);

it('confirms a batch that is still waiting again, and keeps one copy', function (): void {
    ($this->ingest)()->assertStatus(202);
    ($this->ingest)()->assertStatus(202);

    $name = "{$this->environment->uuid}_{$this->golden['batch_id']}.gz";

    expect(($this->stored)())->toBe([$name])
        ->and(file_get_contents($this->spoolPath("incoming/{$name}")))->toBe(formatFixture('batch.ndjson.gz'));
});

it('keeps the waiting copy when its resend is damaged', function (): void {
    ($this->ingest)()->assertStatus(202);

    $damaged = formatFixture('batch.ndjson.gz');
    $damaged[20] = ~$damaged[20];
    ($this->ingest)(body: $damaged)->assertStatus(422);

    $name = "{$this->environment->uuid}_{$this->golden['batch_id']}.gz";

    expect(($this->stored)())->toBe([$name])
        ->and(file_get_contents($this->spoolPath("incoming/{$name}")))->toBe(formatFixture('batch.ndjson.gz'));
});

it('keeps the same batch id of two environments apart', function (): void {
    $other = Environment::factory()->create();

    ($this->ingest)()->assertStatus(202);
    ($this->ingest)(['Authorization' => "Bearer {$other->token}"])->assertStatus(202);

    expect(($this->stored)())->toEqualCanonicalizing([
        "{$this->environment->uuid}_{$this->golden['batch_id']}.gz",
        "{$other->uuid}_{$this->golden['batch_id']}.gz",
    ]);
});

it('confirms a batch that is in quarantine without keeping a second copy', function (): void {
    ($this->ingest)()->assertStatus(202);
    $spool = app(Spool::class);
    $spool->quarantine($sealed = $spool->seal($spool->waiting()));
    $quarantined = $this->spoolPath('quarantine/'.basename($sealed)."/{$this->environment->uuid}_{$this->golden['batch_id']}.gz");

    ($this->ingest)()->assertStatus(202);

    expect(($this->stored)())->toBe([])
        ->and(file_get_contents($quarantined))->toBe(formatFixture('batch.ndjson.gz'));

    // Nothing is confirmed that was not checked in full.
    ($this->ingest)(body: substr(formatFixture('batch.ndjson.gz'), 1))->assertStatus(422);

    expect(($this->stored)())->toBe([]);

    // The same id of another environment is another batch.
    $other = Environment::factory()->create();
    ($this->ingest)(['Authorization' => "Bearer {$other->token}"])->assertStatus(202);

    expect(($this->stored)())->toBe(["{$other->uuid}_{$this->golden['batch_id']}.gz"]);

    config(['laradar.spool.min_free_bytes' => PHP_INT_MAX]);
    app()->forgetInstance(Spool::class);
    ($this->ingest)()->assertStatus(503);
});

it('keeps a batch of which only some records are in quarantine', function (string $path): void {
    $name = "{$this->environment->uuid}_{$this->golden['batch_id']}";
    app(Spool::class)->waiting();
    File::ensureDirectoryExists($this->spoolPath(dirname($path)));
    touch($this->spoolPath(str_replace('<source>', $name, $path)));

    ($this->ingest)()->assertStatus(202);

    expect(($this->stored)())->toBe(["{$name}.gz"]);
})->with([
    'quarantine/records/<source>.set-aside',
    'quarantine/019b6c00-0000-7000-8000-000000000000/<source>.replay',
]);

it('accepts a body of exactly 9 MB', function (): void {
    $body = str_repeat('x', 9 * 1024 * 1024);

    ($this->ingest)(['Laradar-Content-SHA256' => hash('sha256', $body)], $body)->assertStatus(202);

    expect(($this->stored)())->toHaveCount(1);
});

it('refuses a body over 9 MB and keeps nothing', function (): void {
    $body = str_repeat('x', 9 * 1024 * 1024 + 1);

    ($this->ingest)(['Laradar-Content-SHA256' => hash('sha256', $body)], $body)->assertStatus(413);

    expect(($this->stored)())->toBe([]);
});

it('declines batches while disk space is low, and accepts them again afterwards', function (): void {
    config(['laradar.spool.min_free_bytes' => PHP_INT_MAX]);
    app()->forgetInstance(Spool::class);

    ($this->ingest)()->assertStatus(503);

    expect(($this->stored)())->toBe([]);

    config(['laradar.spool.min_free_bytes' => 0]);
    app()->forgetInstance(Spool::class);

    ($this->ingest)()->assertStatus(202);
});

it('never accepts into the reserve of the drainer, however low the floor is set', function (int $floor): void {
    config(['laradar.spool.min_free_bytes' => $floor]);
    app()->forgetInstance(Spool::class);

    $this->freeBytes = 512 * 1024 ** 2 - 1;
    ($this->ingest)()->assertStatus(503);
    expect(($this->stored)())->toBe([]);

    $this->freeBytes++;
    ($this->ingest)()->assertStatus(202);
})->with([0, 100 * 1024 ** 2]);

it('keeps a higher floor as it is set', function (): void {
    config(['laradar.spool.min_free_bytes' => 1024 ** 3]);
    app()->forgetInstance(Spool::class);

    $this->freeBytes = 1024 ** 3 - 1;
    ($this->ingest)()->assertStatus(503);

    $this->freeBytes++;
    ($this->ingest)()->assertStatus(202);
});

it('keeps 5 GB free unless told otherwise', function (): void {
    expect((require config_path('laradar.php'))['spool']['min_free_bytes'])->toBe(5_368_709_120);
});

it('refuses a free-space floor that is not a whole number of bytes', function (string $value): void {
    Env::getRepository()->set('LARADAR_SPOOL_MIN_FREE_BYTES', $value);

    try {
        config(['laradar.spool.min_free_bytes' => (require config_path('laradar.php'))['spool']['min_free_bytes']]);
    } finally {
        Env::getRepository()->clear('LARADAR_SPOOL_MIN_FREE_BYTES');
    }

    app()->forgetInstance(Spool::class);

    expect(fn () => app(Spool::class))->toThrow(InvalidArgumentException::class, 'LARADAR_SPOOL_MIN_FREE_BYTES')
        ->and(($this->ingest)()->getStatusCode())->toBe(500)
        ->and(($this->stored)())->toBe([]);
})->with(['5GB', '', '-1', '1.5', '1e9', 'true', 'null', '99999999999999999999']);

it('does not confirm a batch when the spool cannot be written', function (): void {
    file_put_contents($this->spoolPath(), 'a file where the directory should be');

    ($this->ingest)()->assertStatus(500);

    unlink($this->spoolPath());
});

it('does not blame the token when PostgreSQL is down, and logs nothing of it', function (): void {
    $logged = [];
    Log::listen(function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message->message.print_r(array_map(strval(...), $message->context), true);
    });
    $default = config('database.default');
    config([
        'database.connections.unreachable' => [...config("database.connections.{$default}"), 'port' => 1],
        'database.default' => 'unreachable',
    ]);

    $status = ($this->ingest)()->getStatusCode();

    config(['database.default' => $default]);

    expect($status)->toBe(503)->and(($this->stored)())->toBe([])
        ->and($logged)->toHaveCount(1)
        ->and($logged[0])->toContain(QueryException::class)
        ->not->toContain($this->environment->token)
        ->not->toContain($this->environment->token_hash);
});

it('gives up quickly on a PostgreSQL that accepts connections but never answers', function (): void {
    Exceptions::fake();
    $default = config('database.default');
    config([
        'database.connections.silent' => [
            ...config("database.connections.{$default}"),
            'port' => silentPort(),
        ],
        'database.default' => 'silent',
    ]);

    $startedAt = microtime(true);
    $status = ($this->ingest)()->getStatusCode();
    $seconds = microtime(true) - $startedAt;

    config(['database.default' => $default]);

    expect($status)->toBe(503)->and($seconds)->toBeLessThan(10);
});
