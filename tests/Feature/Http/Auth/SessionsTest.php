<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    $this->user = User::factory()->create(['email' => 'maya@acme.example', 'password' => 'a-long-password']);
    $this->page = '/teams/'.Team::factory()->withMember($this->user)->create()->id.'/environments/create';
    $this->logIn = function (): object {
        $browser = browser();
        $browser->post('/login', ['email' => 'maya@acme.example', 'password' => 'a-long-password'])->assertRedirect('/');

        return $browser;
    };
});

it('ends every session when the password changes elsewhere', function (): void {
    $browsers = [($this->logIn)(), ($this->logIn)()];

    foreach ($browsers as $browser) {
        $browser->get($this->page)->assertOk();
    }

    User::sole()->update(['password' => 'another-long-password']);

    foreach ($browsers as $browser) {
        $browser->get($this->page)->assertRedirect('/login');
        // Not only once.
        $browser->get($this->page)->assertRedirect('/login');
        $browser->get('/login')->assertOk();
    }
});

it('keeps two browsers apart', function (): void {
    $browser = ($this->logIn)();
    browser()->get($this->page)->assertRedirect('/login');

    $browser->get($this->page)->assertOk();
});

it('keeps the session of a login that stores the password again', function (): void {
    Hash::setRounds(5);
    $browser = ($this->logIn)();

    expect(User::sole()->password)->toStartWith('$2y$05$');
    $browser->get($this->page)->assertOk();
});

it('stores sessions encrypted', function (): void {
    ($this->logIn)()->get($this->page);

    expect(sessionPayloads())->not->toBeEmpty()->each->not->toContain('environments');

    config(['session.encrypt' => false]);
    ($this->logIn)()->get($this->page);

    // The same text can be found where it is not encrypted.
    expect(implode("\n", sessionPayloads()))->toContain('environments');
});

it('sends a session that an older version stored in plain text to the login page', function (): void {
    config(['session.encrypt' => false]);
    $browser = ($this->logIn)();
    $browser->get($this->page)->assertOk();

    config(['session.encrypt' => true]);

    $browser->get($this->page)->assertRedirect('/login');
    $browser->get('/login')->assertOk();
});
