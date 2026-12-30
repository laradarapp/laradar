<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * The content of a sample file from the format specification in tests/Formats.
 */
function formatFixture(string $name): string
{
    return file_get_contents(base_path("tests/Formats/fixtures/{$name}"));
}

/**
 * The golden batch, or other samples, with the timestamps of each sample moved by the same amount, so that its first
 * record is one minute old. Use it wherever records are stored: ClickHouse deletes events past the retention, and the
 * fixture ages.
 */
function recentBatch(string ...$names): string
{
    $lines = [];

    foreach ($names ?: ['batch.ndjson'] as $name) {
        $records = array_map(
            fn (string $line): stdClass => json_decode($line, flags: JSON_THROW_ON_ERROR),
            explode("\n", trim(formatFixture($name))),
        );
        $shift = (int) now()->subMinute()->getPreciseTimestamp(6) - $records[0]->timestamp;

        foreach ($records as $record) {
            $lines[] = json_encode([...(array) $record, 'timestamp' => $record->timestamp + $shift]);
        }
    }

    return gzencode(implode("\n", $lines)."\n");
}

/**
 * One request record of the current time, as a line of a batch.
 *
 * @param  array<string, mixed>  $changes
 */
function requestRecord(array $changes = []): string
{
    return json_encode([
        ...json_decode(formatFixture('chunk-no-final-newline.ndjson'), true, flags: JSON_THROW_ON_ERROR),
        'timestamp' => (int) now()->getPreciseTimestamp(6),
        ...$changes,
    ]);
}

/**
 * One record of any type and of the current time, as a line of a batch. The rest is as in the first sample of the type.
 *
 * @param  array<string, mixed>  $changes
 */
function eventRecord(string $type, array $changes = []): string
{
    foreach (explode("\n", trim(formatFixture('chunk-all-types.ndjson').formatFixture('chunk-background.ndjson'))) as $line) {
        $record = json_decode($line, flags: JSON_THROW_ON_ERROR);

        if ($record->type === $type) {
            return json_encode([...(array) $record, 'timestamp' => (int) now()->getPreciseTimestamp(6), ...$changes]);
        }
    }

    throw new InvalidArgumentException("There is no sample of the type {$type}.");
}

/**
 * Opens an event page as the browser does: first the page, then the figures that it asks for afterwards.
 *
 * @return array<string, mixed> its props
 */
function eventPage(User $user, string $url): array
{
    $props = [];

    test()->actingAs($user)->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
        $props = $page->missing('summary')->missing('chart')->missing('table')->toArray()['props'];

        $page->loadDeferredProps('figures', function (AssertableInertia $page) use (&$props): void {
            $props = [...$props, ...$page->toArray()['props']];
        });
    });

    return $props;
}

/**
 * Stores records as the watcher and the drainer do.
 *
 * @param  list<string>  $records
 */
function storeRecords(Environment $environment, array $records): void
{
    test()->acceptBatch(gzencode(implode("\n", $records)), $environment->uuid);
    test()->artisan('laradar:drain --once')->assertSuccessful();
}

/**
 * A browser with cookies of its own, whose session is stored in the database as in production. Use several where one
 * person's session matters to another's.
 */
function browser(): object
{
    config(['session.driver' => 'database']);

    return new class
    {
        /** @var array<string, string> as received, so encrypted */
        private array $cookies = [];

        public function get(string $uri): TestResponse
        {
            return $this->send('GET', $uri);
        }

        /**
         * @param  array<string, mixed>  $data
         */
        public function post(string $uri, array $data = []): TestResponse
        {
            return $this->send('POST', $uri, $data);
        }

        /**
         * @param  array<string, mixed>  $data
         */
        public function send(string $method, string $uri, array $data = []): TestResponse
        {
            // Each of these keeps the user or the session of the request before, which may be another browser's.
            Auth::forgetGuards();
            Session::forgetDrivers();
            app()->forgetInstance('session.store');
            app()->forgetInstance('redirect');

            $response = test()->call($method, $uri, $data, $this->cookies);

            foreach ($response->headers->getCookies() as $cookie) {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }

            return $response;
        }
    };
}

/**
 * @return list<string> what the sessions table holds, decoded from base64, in which nothing could be found
 */
function sessionPayloads(): array
{
    return DB::table('sessions')->pluck('payload')->map(fn (string $payload): string => base64_decode($payload, true))->all();
}
