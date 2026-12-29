<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/**
 * Laravel decodes a JSON body before the application runs, so only a request through public/index.php can
 * show that ours is left alone. Decoded, this body needs more memory than the server is given.
 */
it('never decodes the body, whatever its content type', function (string $path): void {
    $listener = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($listener, false);
    fclose($listener);

    $server = new Process([
        PHP_BINARY, '-d', 'memory_limit=64M', '-S', $address,
        base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'),
    ], public_path());
    $server->start();

    try {
        $server->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'started'));

        $request = curl_init("http://{$address}{$path}");
        curl_setopt_array($request, [
            CURLOPT_POSTFIELDS => '['.str_repeat('0,', 3_500_000).'0]',
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        curl_exec($request);

        // Refused for its missing token, which is the first thing the application checks.
        expect(curl_getinfo($request, CURLINFO_RESPONSE_CODE))->toBe(401);
    } finally {
        $server->stop();
    }
})->with(['/api/v1/ingest', '/api/v1/ingest/?a=b', '/api/v1/%69ngest']);
