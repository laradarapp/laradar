<?php

declare(strict_types=1);

use App\Mail\BrandedMail;
use App\Models\User;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

const PROXY = '10.0.0.5';

beforeEach(function (): void {
    // Every mail waits for a second.
    Sleep::fake();
    mailOn();

    // Reads the setting as a process does that starts with this environment variable.
    $this->trust = function (string $proxies): string {
        Env::getRepository()->set('LARADAR_TRUSTED_PROXIES', $proxies);
        $log = tempnam(sys_get_temp_dir(), 'laradar');
        $previous = ini_set('error_log', $log);

        try {
            config(['trustedproxy' => require config_path('trustedproxy.php')]);

            return file_get_contents($log);
        } finally {
            ini_set('error_log', $previous);
            unlink($log);
            Env::getRepository()->clear('LARADAR_TRUSTED_PROXIES');
        }
    };

    // Over plain HTTP, as from a proxy that ends TLS.
    $this->visit = fn (string $from): TestResponse => $this->withServerVariables(['REMOTE_ADDR' => $from])
        ->get('http://localhost/login', ['X-Forwarded-Proto' => 'https']);
    $this->isEncrypted = function (TestResponse $response): bool {
        $response->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = $page->toArray();
        });

        return isset($props['encryptHistory']);
    };
    $this->ask = fn (string $from, string $client): TestResponse => $this->withServerVariables(['REMOTE_ADDR' => $from])
        ->post('http://localhost/forgot-password', ['email' => 'nobody@acme.example'], ['X-Forwarded-For' => $client]);
    $this->useUp = function (string $from, string $client): void {
        foreach (range(1, 5) as $ignored) {
            ($this->ask)($from, $client)->assertSessionHasNoErrors();
        }

        ($this->ask)($from, $client)->assertSessionHasErrors('email');
    };
});

it('takes the scheme from a trusted proxy', function (string $setting): void {
    ($this->trust)($setting);

    $response = ($this->visit)(PROXY)->assertOk();

    expect($response->getCookie(config('session.cookie'), decrypt: false)->isSecure())->toBeTrue()
        ->and(($this->isEncrypted)($response))->toBeTrue()
        ->and(request()->isSecure())->toBeTrue();
})->with(['an address' => PROXY, 'a range among others' => '192.0.2.1, 10.0.0.0/8']);

it('limits each client behind a trusted proxy by itself', function (): void {
    ($this->trust)(PROXY);

    ($this->useUp)(PROXY, '203.0.113.7');

    ($this->ask)(PROXY, '203.0.113.8')->assertSessionHasNoErrors();
});

it('believes nobody else', function (string $setting): void {
    ($this->trust)($setting);

    $response = ($this->visit)('10.0.0.6')->assertOk();

    expect($response->getCookie(config('session.cookie'), decrypt: false)->isSecure())->toBeFalse()
        ->and(($this->isEncrypted)($response))->toBeFalse();

    // Another client for each attempt would otherwise never reach the limit.
    ($this->useUp)('10.0.0.6', '203.0.113.7');
    ($this->ask)('10.0.0.6', '203.0.113.8')->assertSessionHasErrors('email');
})->with(['another address' => PROXY, 'nobody' => '']);

it('never trusts whoever connects', function (string $setting, bool $isProxyTrusted): void {
    expect(($this->trust)($setting))->toContain('are ignored')
        ->and(($this->isEncrypted)(($this->visit)('10.0.0.6')))->toBeFalse()
        ->and(($this->isEncrypted)(($this->visit)(PROXY)))->toBe($isProxyTrusted);
})->with([
    '*' => ['*', false],
    '**' => ['**', false],
    'REMOTE_ADDR' => ['REMOTE_ADDR', false],
    'beside an address' => [PROXY.', REMOTE_ADDR', true],
]);

it('says nothing about addresses', function (): void {
    expect(($this->trust)(PROXY))->toBe('');
});

it('mails links on APP_URL, whatever host a trusted proxy names', function (): void {
    ($this->trust)(PROXY);
    config(['app.url' => 'https://laradar.example']);
    $user = User::factory()->create();

    $this->withServerVariables(['REMOTE_ADDR' => PROXY])->post(
        'http://localhost/forgot-password',
        ['email' => $user->email],
        ['X-Forwarded-Host' => 'evil.example', 'X-Forwarded-Proto' => 'https'],
    )->assertSessionHasNoErrors();

    // It is believed, so the test can fail.
    expect(request()->getHost())->toBe('evil.example');
    Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail): bool => str_starts_with($mail->link, 'https://laradar.example/reset-password/')
        && ! str_contains($mail->render(), 'evil.example'));
});
