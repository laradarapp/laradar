<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;

it('creates a user from its options', function (): void {
    $this->artisan('laradar:user', [
        '--name' => 'Maya', '--email' => 'Maya@Acme.example', '--team' => 'Acme', '--password' => 'a-long-password',
    ])->assertSuccessful();

    expect(User::sole()->email)->toBe('maya@acme.example')
        ->and(Team::sole()->name)->toBe('Acme');
});

it('asks for whatever is missing', function (): void {
    $this->artisan('laradar:user', ['--name' => 'Maya'])
        ->expectsQuestion('Email address', 'maya@acme.example')
        ->expectsQuestion('Team name', 'Acme')
        ->expectsQuestion('Password', 'a-long-password')
        ->assertSuccessful();

    expect(User::sole()->name)->toBe('Maya');
});

it('refuses an email address that is already used, whatever its case', function (): void {
    User::factory()->create(['email' => 'maya@acme.example']);

    $this->artisan('laradar:user', [
        '--name' => 'Maya', '--email' => 'MAYA@acme.example', '--team' => 'Acme', '--password' => 'a-long-password',
    ])->assertFailed();

    expect(User::count())->toBe(1)->and(Team::count())->toBe(0);
});

it('refuses invalid input', function (array $override): void {
    $this->artisan('laradar:user', [
        '--name' => 'Maya', '--email' => 'maya@acme.example', '--team' => 'Acme', '--password' => 'a-long-password',
        ...$override,
    ])->assertFailed();

    expect(User::count())->toBe(0);
})->with([
    'empty name' => [['--name' => '']],
    'bad email address' => [['--email' => 'maya']],
    'empty team' => [['--team' => '']],
    'password of 11 characters' => [['--password' => str_repeat('x', 11)]],
]);

it('accepts a password of 12 characters', function (): void {
    $this->artisan('laradar:user', [
        '--name' => 'Maya', '--email' => 'maya@acme.example', '--team' => 'Acme', '--password' => str_repeat('x', 12),
    ])->assertSuccessful();

    expect(User::count())->toBe(1);
});
