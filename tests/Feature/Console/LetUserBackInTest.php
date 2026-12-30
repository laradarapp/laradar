<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

beforeEach(function (): void {
    $this->user = User::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')
        ->create(['email' => 'maya@acme.example', 'password' => 'a-long-password']);
    $this->logIn = fn (object $browser, string $password) => $browser
        ->post('/login', ['email' => 'maya@acme.example', 'password' => $password]);
});

afterEach(function (): void {
    // Neither option creates anything.
    expect(User::count())->toBe(1)->and(Team::count())->toBe(0);
});

it('gives a user a new password, which ends their sessions and leaves two-factor login on', function (): void {
    $token = Password::createToken($this->user);
    $browser = browser();
    ($this->logIn)($browser, 'a-long-password')->assertRedirect('/two-factor');
    $browser->post('/two-factor', ['code' => twoFactorCode('JBSWY3DPEHPK3PXP')]);
    $browser->get('/profile')->assertOk();

    $this->artisan('laradar:user', ['--reset-password' => true])
        ->expectsQuestion('Email address', 'Maya@Acme.example')
        ->expectsQuestion('New password', 'another-long-password')
        ->expectsOutput('maya@acme.example has a new password, and is logged out everywhere.')
        ->assertSuccessful();

    $browser->get('/profile')->assertRedirect('/login');
    ($this->logIn)(browser(), 'a-long-password')->assertSessionHasErrors('email');
    ($this->logIn)(browser(), 'another-long-password')->assertRedirect('/two-factor');
    expect(Password::tokenExists($this->user->fresh(), $token))->toBeFalse();
});

it('turns two-factor login off, also when APP_KEY is lost', function (): void {
    $lost = new Encrypter(random_bytes(32), 'AES-256-CBC');
    DB::table('users')->update(['two_factor_secret' => $lost->encryptString('JBSWY3DPEHPK3PXP')]);

    $this->artisan('laradar:user', ['--disable-two-factor' => true, '--email' => 'maya@acme.example'])
        ->expectsOutput('Two-factor login is off for maya@acme.example.')
        ->assertSuccessful();

    $browser = browser();
    ($this->logIn)($browser, 'a-long-password')->assertRedirect('/');
    $browser->get('/profile')->assertOk();
});

it('does both together', function (): void {
    $this->artisan('laradar:user', [
        '--reset-password' => true, '--disable-two-factor' => true,
        '--email' => 'maya@acme.example', '--password' => 'another-long-password',
    ])->assertSuccessful();

    $browser = browser();
    ($this->logIn)($browser, 'another-long-password')->assertRedirect('/');
    $browser->get('/profile')->assertOk();
});

it('changes nothing when it cannot do what was asked', function (array $options, string $message): void {
    $before = DB::table('users')->first();

    $this->artisan('laradar:user', ['--reset-password' => true, '--disable-two-factor' => true, ...$options])
        ->expectsOutput($message)
        ->assertFailed();

    expect(DB::table('users')->first())->toEqual($before);
})->with([
    'unknown address' => [
        ['--email' => 'sam@acme.example', '--password' => 'another-long-password'],
        'Nobody logs in with sam@acme.example.',
    ],
    'password of 11 characters' => [
        ['--email' => 'maya@acme.example', '--password' => str_repeat('x', 11)],
        'The password field must be at least 12 characters.',
    ],
]);
