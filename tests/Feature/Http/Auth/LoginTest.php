<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;
use Illuminate\Hashing\BcryptHasher;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create(['email' => 'maya@acme.example', 'password' => 'a-long-password']);
    $this->team = Team::factory()->withMember($this->user)->create();
    $this->attempt = fn (string $email, string $password) => $this->post('/login', ['email' => $email, 'password' => $password]);
});

it('shows the login page', function (): void {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Auth/Login')->where('user', null));
});

it('logs in and starts a new session', function (): void {
    $this->get('/login');
    $sessionId = session()->getId();

    ($this->attempt)('maya@acme.example', 'a-long-password')->assertRedirect('/');

    $this->assertAuthenticatedAs($this->user);
    expect(session()->getId())->not->toBe($sessionId);
});

it('returns to the page that asked for the login', function (): void {
    $this->get("/teams/{$this->team->id}/environments")->assertRedirect('/login');

    ($this->attempt)('maya@acme.example', 'a-long-password')->assertRedirect("/teams/{$this->team->id}/environments");
});

it('ignores the case of the email address', function (): void {
    ($this->attempt)('Maya@ACME.example', 'a-long-password')->assertRedirect('/');

    $this->assertAuthenticated();
});

it('still accepts a password that is shorter than a new one may be', function (): void {
    $this->user->update(['password' => 'eight888']);

    ($this->attempt)('maya@acme.example', 'eight888')->assertRedirect('/');

    $this->assertAuthenticated();
});

it('gives the same answer for an unknown address and a wrong password', function (): void {
    ($this->attempt)('maya@acme.example', 'wrong')->assertSessionHasErrors('email');
    $wrongPassword = session('errors')->first('email');

    ($this->attempt)('nobody@acme.example', 'wrong')->assertSessionHasErrors(['email' => $wrongPassword]);

    $this->assertGuest();
});

it('hashes once per attempt, whether or not the address has an account', function (string $email): void {
    $hasher = new class extends BcryptHasher
    {
        public int $hashes = 0;

        public function make(#[SensitiveParameter] $value, array $options = []): string
        {
            $this->hashes++;

            return parent::make($value, $options);
        }

        public function check(#[SensitiveParameter] $value, $hashedValue, array $options = []): bool
        {
            $this->hashes++;

            return parent::check($value, $hashedValue, $options);
        }
    };
    Hash::extend('counting', fn (): BcryptHasher => $hasher);
    config(['hashing.driver' => 'counting']);
    app()->forgetInstance('hash.driver');

    ($this->attempt)($email, 'wrong')->assertSessionHasErrors('email');

    expect($hasher->hashes)->toBe(1);
})->with(['maya@acme.example', 'nobody@acme.example']);

it('accepts the longest address the form allows', function (): void {
    config(['cache.default' => 'database']);
    // Laravel's email rule refuses more than 254 characters.
    $email = str_pad(str_repeat('a', 64).'@'.str_repeat(str_repeat('b', 60).'.', 3), 254, 'c');

    ($this->attempt)($email, 'wrong')
        ->assertSessionHasErrors(['email' => 'That email address and password do not match an account.']);
});

it('stores the password again when the hashing cost has changed', function (): void {
    Hash::setRounds(5);

    ($this->attempt)('maya@acme.example', 'a-long-password')->assertRedirect('/');

    expect($this->user->refresh()->password)->toStartWith('$2y$05$')
        ->and(password_verify('a-long-password', $this->user->password))->toBeTrue();
});

it('blocks the sixth attempt for a minute, even with the right password', function (): void {
    $this->freezeTime();

    foreach (range(1, 5) as $ignored) {
        ($this->attempt)('maya@acme.example', 'wrong')->assertSessionHasErrors('email');
    }

    ($this->attempt)('maya@acme.example', 'a-long-password')->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->travel(61)->seconds();

    ($this->attempt)('maya@acme.example', 'a-long-password')->assertRedirect('/');
    $this->assertAuthenticated();
});

it('forgets failures after a successful login', function (): void {
    foreach (range(1, 2) as $ignored) {
        foreach (range(1, 4) as $alsoIgnored) {
            ($this->attempt)('maya@acme.example', 'wrong');
        }

        ($this->attempt)('maya@acme.example', 'a-long-password')->assertRedirect('/');
        $this->post('/logout');
    }
});

it('logs out and discards the session', function (): void {
    $this->actingAs($this->user)->withSession(['kept' => 'value'])
        ->post('/logout')
        ->assertRedirect('/login')
        ->assertSessionMissing('kept');

    $this->assertGuest();
});

it('makes the browser history unreadable after logging out', function (): void {
    $page = function (string $url): array {
        $this->get($url)->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = $page->toArray();
        });

        return $props;
    };

    $this->actingAs($this->user)->post('/logout');

    expect($page('https://localhost/login'))->toMatchArray(['encryptHistory' => true, 'clearHistory' => true])
        ->and($page('https://localhost/login'))->toHaveKey('encryptHistory')->not->toHaveKey('clearHistory')
        // Browsers cannot encrypt over plain HTTP, and Inertia would fail to open the page.
        ->and($page('http://localhost/login'))->not->toHaveKey('encryptHistory');
});

it('offers no registration', function (): void {
    $this->get('/register')->assertNotFound();

    expect(array_filter(array_keys(Route::getRoutes()->getRoutesByName()), fn (string $name): bool => str_contains($name, 'register')))
        ->toBe([]);
});

it('limits the failures of one network, whatever addresses it tries', function (): void {
    $from = fn (string $ip, string $email, string $password = 'wrong') => $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post('/login', ['email' => $email, 'password' => $password]);
    $this->freezeSecond();

    // All within one network of 64 bits. A login that is right does not count, and takes none of the others back.
    foreach (range(1, 50) as $number) {
        $from(sprintf('2001:db8:1:2:%x::1', $number), "nobody-{$number}@acme.example")
            ->assertSessionHasErrors(['email' => 'That email address and password do not match an account.']);

        if ($number % 10 === 5) {
            $from('2001:db8:1:2::7', 'maya@acme.example', 'a-long-password')->assertSessionHasNoErrors();
            $this->post('/logout');
        }
    }

    $from('2001:db8:1:2:ffff::1', 'maya@acme.example', 'a-long-password')
        ->assertSessionHasErrors(['email' => 'Too many attempts. Try again in 10 minutes.']);
    $this->assertGuest();

    // Another network, and the same one later.
    $from('2001:db8:1:3::1', 'maya@acme.example', 'a-long-password')->assertSessionHasNoErrors();
    $this->post('/logout');
    $this->travel(601)->seconds();
    $from('2001:db8:1:2::1', 'maya@acme.example', 'a-long-password')->assertSessionHasNoErrors();
});

it('counts every IPv4 address by itself, also within IPv6', function (string $first, string $second): void {
    foreach (range(1, 50) as $number) {
        $this->withServerVariables(['REMOTE_ADDR' => $first])->post('/login', ['email' => "nobody-{$number}@acme.example", 'password' => 'wrong']);
    }

    $attempt = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post('/login', ['email' => 'maya@acme.example', 'password' => 'a-long-password']);

    $attempt($first)->assertSessionHasErrors('email');
    $attempt($second)->assertSessionHasNoErrors();
})->with([['192.0.2.1', '192.0.2.2'], ['::ffff:192.0.2.1', '::ffff:192.0.2.2']]);

it('does not count for the network what one address and account were refused', function (): void {
    foreach (range(1, 60) as $ignored) {
        ($this->attempt)('nobody@acme.example', 'wrong');
    }

    ($this->attempt)('maya@acme.example', 'a-long-password')->assertSessionHasNoErrors();
});
