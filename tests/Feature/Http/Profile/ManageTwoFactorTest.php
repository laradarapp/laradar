<?php

declare(strict_types=1);

use App\Actions\Auth\StartTwoFactorAction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia;

const PASSWORD = ['password' => 'a-long-password'];

beforeEach(function (): void {
    $this->freezeSecond();

    $this->user = User::factory()->create(['email' => 'maya@acme.example', 'password' => 'a-long-password']);
    $this->flashed = function (TestResponse $response, string $key): mixed {
        $response->assertSessionHasNoErrors()->assertRedirect('/profile')->assertInertiaFlash($key);

        return session()->get(SessionKey::FLASH_DATA)[$key];
    };
    // Turns two-factor login on, and gives the secret and the recovery codes.
    $this->enrol = function (): array {
        $this->actingAs($this->user);
        ['secret' => $secret] = ($this->flashed)($this->post('/profile/two-factor', PASSWORD), 'two_factor_setup');
        $codes = ($this->flashed)($this->post('/profile/two-factor/confirmation', ['code' => twoFactorCode($secret)]), 'recovery_codes');

        return [$secret, $codes];
    };
    $this->twoFactorProp = function (): ?array {
        $prop = null;
        // Read again, as each real request does.
        $this->actingAs($this->user->fresh())->get('/profile')->assertInertia(function (AssertableInertia $page) use (&$prop): void {
            $prop = $page->toArray()['props']['two_factor'];
        });

        return $prop;
    };
    $this->row = fn (): array => (array) DB::table('users')
        ->where('id', $this->user->id)
        ->first(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step']);
});

it('changes nothing at login while it is only started', function (): void {
    $team = Team::factory()->withMember($this->user)->create();
    $setup = ($this->flashed)($this->actingAs($this->user)->post('/profile/two-factor', PASSWORD), 'two_factor_setup');

    expect($setup['secret'])->toMatch('/^[A-Z2-7]{32}$/')
        ->and($setup['qr_code'])->toStartWith('<svg')->not->toContain($setup['secret'])
        ->and(($this->row)()['two_factor_secret'])->not->toContain($setup['secret'])
        ->and(($this->twoFactorProp)())->toBeNull();

    $this->get("/teams/{$team->id}/members")
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('members.0.has_two_factor', false));

    $this->post('/logout');
    $this->post('/login', ['email' => 'maya@acme.example', ...PASSWORD])->assertRedirect('/');
    $this->assertAuthenticated();
});

it('turns on with a code of the new secret, which cannot log in afterwards', function (): void {
    [$secret, $codes] = ($this->enrol)();

    expect(($this->twoFactorProp)())
        ->toBe(['since' => now()->toJSON(), 'recovery_codes_left' => 8, 'recovery_codes_total' => 8]);

    $this->post('/logout');
    $this->post('/login', ['email' => 'maya@acme.example', ...PASSWORD])->assertRedirect('/two-factor');
    $this->post('/two-factor', ['code' => twoFactorCode($secret)])->assertSessionHasErrors('code');
    $this->assertGuest();
    $this->post('/two-factor', ['code' => twoFactorCode($secret, 1)])->assertSessionHasNoErrors();
    $this->assertAuthenticated();

    $this->post('/logout');
    $this->post('/login', ['email' => 'maya@acme.example', ...PASSWORD]);
    $this->post('/two-factor', ['recovery_code' => $codes[3]])->assertSessionHasNoErrors();
    $this->assertAuthenticated();
    expect(($this->twoFactorProp)()['recovery_codes_left'])->toBe(7);
});

it('stays off after a wrong code, or one of a secret that was replaced', function (): void {
    $this->actingAs($this->user);
    ['secret' => $old] = ($this->flashed)($this->post('/profile/two-factor', PASSWORD), 'two_factor_setup');
    ['secret' => $new] = ($this->flashed)($this->post('/profile/two-factor', PASSWORD), 'two_factor_setup');
    expect($new)->not->toBe($old);

    foreach (['', '000000', twoFactorCode($old)] as $code) {
        $this->post('/profile/two-factor/confirmation', ['code' => $code])->assertSessionHasErrors('code');
    }

    expect(($this->twoFactorProp)())->toBeNull();

    $this->post('/profile/two-factor/confirmation', ['code' => twoFactorCode($new)])->assertSessionHasNoErrors();
    expect(($this->twoFactorProp)())->not->toBeNull();
});

it('starts afresh, whatever an earlier secret left behind', function (): void {
    // A code of the last step, or of an earlier one, is refused.
    DB::table('users')->where('id', $this->user->id)
        ->update(['two_factor_last_step' => intdiv(now()->getTimestamp(), 30) + 5, 'two_factor_recovery_codes' => '["old"]']);
    $this->actingAs($this->user);

    ['secret' => $secret] = ($this->flashed)($this->post('/profile/two-factor', PASSWORD), 'two_factor_setup');

    expect(($this->row)()['two_factor_recovery_codes'])->toBeNull();
    $this->post('/profile/two-factor/confirmation', ['code' => twoFactorCode($secret)])->assertSessionHasNoErrors();
});

it('confirms nothing that was not started, and nothing twice', function (): void {
    $this->actingAs($this->user)->post('/profile/two-factor/confirmation', ['code' => '000000'])->assertSessionHasErrors('code');

    [$secret] = ($this->enrol)();
    $before = ($this->row)();

    $this->post('/profile/two-factor/confirmation', ['code' => twoFactorCode($secret, 1)])->assertSessionHasErrors('code');
    expect(($this->row)())->toBe($before);
});

it('refuses the sixth code in a minute when turning on', function (): void {
    $this->actingAs($this->user);
    ['secret' => $secret] = ($this->flashed)($this->post('/profile/two-factor', PASSWORD), 'two_factor_setup');

    foreach (range(1, 5) as $ignored) {
        $this->post('/profile/two-factor/confirmation', ['code' => '000000']);
    }

    $this->post('/profile/two-factor/confirmation', ['code' => twoFactorCode($secret)])
        ->assertSessionHasErrors(['code' => 'Too many attempts. Try again in 60 seconds.']);
    expect(($this->twoFactorProp)())->toBeNull();
});

it('does not start again while it is on', function (): void {
    ($this->enrol)();
    $before = ($this->row)();

    $this->post('/profile/two-factor', PASSWORD)->assertSessionHasErrors(['password' => 'Two-factor login is already on.']);

    expect(($this->row)())->toBe($before);
});

it('makes eight recovery codes, and stores only their hashes', function (): void {
    [, $codes] = ($this->enrol)();

    expect($codes)->toHaveCount(8)->each->toMatch('/^([a-z2-7]{4}-){3}[a-z2-7]{4}$/')
        ->and(array_unique($codes))->toHaveCount(8);

    $stored = ($this->row)()['two_factor_recovery_codes'];

    foreach ($codes as $code) {
        expect($stored)->not->toContain($code)->not->toContain(str_replace('-', '', $code));
    }
});

it('replaces the recovery codes', function (): void {
    [, $old] = ($this->enrol)();
    $new = ($this->flashed)($this->post('/profile/recovery-codes', PASSWORD), 'recovery_codes');

    expect($new)->toHaveCount(8)->and(array_intersect($new, $old))->toBe([]);

    $this->post('/logout');
    $this->post('/login', ['email' => 'maya@acme.example', ...PASSWORD]);
    $this->post('/two-factor', ['recovery_code' => $old[0]])->assertSessionHasErrors('recovery_code');
    $this->post('/two-factor', ['recovery_code' => $new[0]])->assertSessionHasNoErrors();
    $this->assertAuthenticated();
});

it('makes no recovery codes while it is off', function (): void {
    $this->actingAs($this->user)->post('/profile/recovery-codes', PASSWORD)
        ->assertSessionHasErrors(['password' => 'Two-factor login is off.']);

    expect(($this->row)()['two_factor_recovery_codes'])->toBeNull();
});

it('turns off, and forgets everything', function (): void {
    ($this->enrol)();

    $this->delete('/profile/two-factor', PASSWORD)->assertRedirect('/profile')
        ->assertInertiaFlash('notice', 'Two-factor login is off.');

    expect(array_filter(($this->row)()))->toBe([]);

    $this->post('/logout');
    $this->post('/login', ['email' => 'maya@acme.example', ...PASSWORD])->assertRedirect('/');
    $this->assertAuthenticated();
});

it('asks for the password each time, at most five times a minute', function (string $method, string $url, bool $isOn): void {
    if ($isOn) {
        ($this->enrol)();
    }

    $this->actingAs($this->user);
    $before = ($this->row)();

    $this->call($method, $url)->assertSessionHasErrors('password');

    foreach (range(1, 5) as $ignored) {
        $this->call($method, $url, ['password' => 'wrong'])->assertSessionHasErrors(['password' => 'That is not your password.']);
    }

    $this->call($method, $url, PASSWORD)->assertSessionHasErrors(['password' => 'Too many attempts. Try again in 60 seconds.']);
    expect(($this->row)())->toBe($before);
})->with([
    'turning on' => ['POST', '/profile/two-factor', false],
    'new recovery codes' => ['POST', '/profile/recovery-codes', true],
    'turning off' => ['DELETE', '/profile/two-factor', true],
]);

it('shows the secret and the codes once, and stores neither in plain text', function (bool $isEncrypted): void {
    // Without encryption they can be found, which shows that the test can fail.
    config(['session.encrypt' => $isEncrypted]);
    $browser = browser();
    $browser->post('/login', ['email' => 'maya@acme.example', ...PASSWORD])->assertRedirect('/');

    $setup = ($this->flashed)($browser->post('/profile/two-factor', PASSWORD), 'two_factor_setup');
    expect(str_contains(implode("\n", sessionPayloads()), $setup['secret']))->toBe(! $isEncrypted);

    $browser->get('/profile')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->hasFlash('two_factor_setup.secret', $setup['secret'])
        ->where('two_factor', null));
    $browser->get('/profile')->assertDontSee($setup['secret'])
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->missingFlash('two_factor_setup'));

    $codes = ($this->flashed)(
        $browser->post('/profile/two-factor/confirmation', ['code' => twoFactorCode($setup['secret'])]),
        'recovery_codes',
    );
    expect(str_contains(implode("\n", sessionPayloads()), $codes[0]))->toBe(! $isEncrypted);

    $props = [];
    $browser->get('/profile')->assertInertia(function (AssertableInertia $page) use (&$props, $codes): void {
        $props = $page->hasFlash('recovery_codes', $codes)->toArray()['props'];
    });
    expect(json_encode($props))->not->toContain($codes[0]);
    $browser->get('/profile')->assertDontSee($codes[0]);
})->with(['encrypted' => [true], 'not encrypted' => [false]]);

it('can be turned off, and started again, when APP_KEY is lost', function (): void {
    ($this->enrol)();

    // The model keeps one encrypter for its casts, and the action has its own from the container.
    $lost = new Encrypter(random_bytes(32), 'AES-256-CBC');
    DB::table('users')->update(['two_factor_secret' => $lost->encryptString('JBSWY3DPEHPK3PXP')]);

    $this->delete('/profile/two-factor', PASSWORD)->assertSessionHasNoErrors()->assertRedirect('/profile');
    expect(array_filter(($this->row)()))->toBe([]);

    DB::table('users')->update(['two_factor_secret' => $lost->encryptString('JBSWY3DPEHPK3PXP')]);
    $setup = app(StartTwoFactorAction::class)($this->user->fresh());

    expect($this->user->fresh()->two_factor_secret)->toBe($setup->secret);
});
