<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\Process\Process;

/*
 * Ingest needs PHP to leave request bodies alone (`enable_post_data_reading = Off`), and the setting counts for the pages
 * as well. PHP takes it only at its start, so these tests talk to a server of their own, on the test databases.
 */

describe('on a server that does not read bodies', function (): void {
    beforeEach(function (): void {
        // The server only sees rows that are committed, so none of this may happen on the connection of RefreshDatabase.
        $this->defaultConnection = config('database.default');
        config([
            'database.connections.committed' => config("database.connections.{$this->defaultConnection}"),
            'database.default' => 'committed',
        ]);

        $listener = stream_socket_server('tcp://127.0.0.1:0');
        $this->address = stream_socket_get_name($listener, false);
        fclose($listener);

        $this->server = new Process([
            PHP_BINARY, '-d', 'enable_post_data_reading=0', '-d', 'post_max_size=9M', '-S', $this->address,
            base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'),
        ], public_path(), [
            // In `testing`, Laravel does not check CSRF tokens.
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'DB_DATABASE' => DB::connection()->getDatabaseName(),
            'CLICKHOUSE_DATABASE' => config('laradar.clickhouse.database'),
            'LARADAR_SPOOL_PATH' => $this->spoolPath(),
            'SESSION_DRIVER' => 'database',
            'CACHE_STORE' => 'database',
            'LOG_CHANNEL' => 'stderr',
        ]);
        $this->server->start();
        $this->server->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'started'));

        $this->browser = curl_init();
        // Keeps cookies from one request to the next, without a file.
        curl_setopt_array($this->browser, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);

        /** Sends a form as Inertia does, and gives the status. */
        $this->send = function (string $method, string $path, array $data = [], string $contentType = 'application/json'): int {
            $cookies = implode("\n", curl_getinfo($this->browser, CURLINFO_COOKIELIST));
            preg_match('/\tXSRF-TOKEN\t(\S+)/', $cookies, $token);

            curl_setopt_array($this->browser, ($method === 'GET' ? [] : [
                CURLOPT_POSTFIELDS => $contentType === 'application/json' ? json_encode($data) : http_build_query($data),
            ]) + [
                CURLOPT_URL => "http://{$this->address}{$path}",
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => [
                    'X-Requested-With: XMLHttpRequest', 'X-Inertia: true', 'Accept: text/html, application/xhtml+xml',
                    'X-XSRF-TOKEN: '.rawurldecode($token[1] ?? ''), "Content-Type: {$contentType}",
                ],
            ]);
            curl_exec($this->browser);

            return curl_getinfo($this->browser, CURLINFO_RESPONSE_CODE);
        };

        $this->user = User::factory()->create();
        // The first page gives the browser its session and its CSRF token.
        ($this->send)('GET', '/');
        $this->loggedIn = fn (): bool => DB::table('sessions')->where('user_id', $this->user->id)->exists();
    });

    afterEach(function (): void {
        $this->server->stop();

        try {
            // In this order, because an environment keeps its team from being deleted.
            foreach (['environments', 'teams', 'users', 'sessions', 'cache'] as $table) {
                DB::table($table)->delete();
            }
        } finally {
            // Whatever failed, the next test must not commit what it stores.
            config(['database.default' => $this->defaultConnection]);
            DB::purge('committed');
        }
    });

    it('takes the forms of every method while PHP does not read the body', function (): void {
        $environment = Environment::factory()->for(Team::factory()->hasAttached($this->user, ['role' => 'owner', 'joined_at' => now()]))->create();

        expect(($this->loggedIn)())->toBeFalse()
            ->and(($this->send)('POST', '/login', ['email' => $this->user->email, 'password' => 'password']))->toBe(302)
            ->and(($this->loggedIn)())->toBeTrue()
            ->and(($this->send)('PUT', "/environments/{$environment->uuid}", ['name' => 'Shop', 'classification' => 'Staging']))->toBe(303)
            ->and($environment->refresh()->only('name', 'classification'))->toBe(['name' => 'Shop', 'classification' => 'Staging'])
            // Without its body, the deletion would be refused for the missing password.
            ->and(($this->send)('DELETE', "/environments/{$environment->uuid}", ['password' => 'password']))->toBe(303)
            ->and(Environment::query()->whereKey($environment->id)->exists())->toBeFalse();
    });

    it('shows with a form in the format of a browser that PHP really does not read the body', function (): void {
        ($this->send)('POST', '/login', ['email' => $this->user->email, 'password' => 'password'], 'application/x-www-form-urlencoded');

        expect(($this->loggedIn)())->toBeFalse();
    });
});

it('has no form that would be sent in another format than JSON', function (): void {
    $sources = collect(File::allFiles(resource_path('js')))
        ->filter(fn (SplFileInfo $file): bool => preg_match('/\.(vue|js)$/', $file->getFilename()) === 1);
    // An attribute may contain ">", as an arrow function does.
    $pattern = '/new FormData|forceFormData|type="file"|<form\b(?:[^>"]|"[^"]*")*\s:?action=/';

    expect($sources)->not->toBeEmpty()
        ->and($sources->filter(fn (SplFileInfo $file): bool => preg_match($pattern, $file->getContents()) === 1)
            ->map->getRelativePathname()->values()->all())
        ->toBe([], 'PHP does not read request bodies in the release image, so such a form would arrive empty there.');
});
