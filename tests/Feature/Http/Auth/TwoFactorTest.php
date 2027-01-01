<?php

declare(strict_types=1);

use App\Actions\Auth\VerifyTwoFactorAction;
use App\DTOs\Auth\TwoFactorDto;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

beforeEach(function (): void {
    $this->freezeSecond();

    $this->user = User::factory()->withTwoFactor(SECRET)->create(['email' => 'maya@acme.example', 'password' => 'a-long-password']);
    $this->team = Team::factory()->withMember($this->user)->create();
    // Gives the right password, and owes the code.
    $this->pending = function (): object {
        $browser = browser();
        $browser->post('/login', ['email' => 'maya@acme.example', 'password' => 'a-long-password'])->assertRedirect('/two-factor');

        return $browser;
    };
    $this->storeRecoveryCodes = fn (string ...$codes) => $this->user->forceFill([
        'two_factor_recovery_codes' => array_map(fn (string $code): string => hash('sha256', $code), $codes),
    ])->save();
    $this->logged = [];
    Log::listen(function ($message): void {
        $this->logged[] = json_encode([$message->message, $message->context]);
    });
});

it('opens nothing but the page for the code after the password alone', function (): void {
    $environment = Environment::factory()->for($this->team)->create();
    $browser = ($this->pending)();

    foreach (['/', '/profile', "/teams/{$this->team->id}/members", "/environments/{$environment->uuid}/requests"] as $page) {
        $browser->get($page)->assertRedirect('/login');
    }

    $browser->get('/two-factor')->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Auth/TwoFactor')->where('user', null));
});

it('signs in with the right code, in a new session, and goes on to the page first asked for', function (): void {
    $browser = browser();
    $browser->get("/teams/{$this->team->id}/members")->assertRedirect('/login');
    $ids = fn (): array => DB::table('sessions')->pluck('id')->all();

    $guest = $ids();
    $browser->post('/login', ['email' => 'maya@acme.example', 'password' => 'a-long-password'])->assertRedirect('/two-factor');
    $pending = $ids();
    expect($pending)->toHaveCount(1)->not->toBe($guest);

    $browser->post('/two-factor', ['code' => twoFactorCode(SECRET)])->assertSessionHasNoErrors()->assertRedirect("/teams/{$this->team->id}/members");
    expect($ids())->toHaveCount(1)->not->toBe($pending);

    $browser->get('/profile')->assertOk();
    $browser->get('/two-factor')->assertRedirect('/');
    expect($this->logged)->toBe([]);
});

it('leads somebody who has not given the password to the login page', function (): void {
    $this->get('/two-factor')->assertRedirect('/login');
    $this->post('/two-factor', ['code' => twoFactorCode(SECRET)])->assertRedirect('/login');

    $this->assertGuest();
});

it('accepts a code only once, and none from before it', function (): void {
    [$first, $second] = [($this->pending)(), ($this->pending)()];
    $first->post('/two-factor', ['code' => twoFactorCode(SECRET)])->assertSessionHasNoErrors()->assertRedirect('/');

    foreach ([0, -1] as $steps) {
        $second->post('/two-factor', ['code' => twoFactorCode(SECRET, $steps)])
            ->assertSessionHasErrors(['code' => 'That code is wrong or was already used.']);
    }

    $second->get('/profile')->assertRedirect('/login');
    $second->post('/two-factor', ['code' => twoFactorCode(SECRET, 1)])->assertSessionHasNoErrors()->assertRedirect('/profile');
});

it('allows a clock to be wrong by one step', function (int $steps, bool $isAccepted): void {
    $browser = ($this->pending)();
    $browser->post('/two-factor', ['code' => twoFactorCode(SECRET, $steps)]);

    $browser->get('/profile')->assertStatus($isAccepted ? 200 : 302);
})->with([[-2, false], [-1, true], [1, true], [2, false]]);

it('accepts a code typed with a space, and refuses what is none', function (): void {
    $browser = ($this->pending)();
    $code = twoFactorCode(SECRET);

    foreach (['', 'abcdef', '12345', "{$code}0", ['x']] as $wrong) {
        $browser->post('/two-factor', ['code' => $wrong])->assertSessionHasErrors('code');
        $browser->get('/profile')->assertRedirect('/login');
    }

    $browser->post('/two-factor', ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertSessionHasNoErrors()->assertRedirect('/profile');
});

it('accepts each recovery code once, however it is typed', function (): void {
    ($this->storeRecoveryCodes)('abcdefgh234567ab', 'zzzzyyyyxxxxwwww');

    ($this->pending)()->post('/two-factor', ['recovery_code' => 'ABCD-efgh 2345-67ab'])->assertSessionHasNoErrors()->assertRedirect('/');
    expect($this->user->fresh()->two_factor_recovery_codes)->toBe([hash('sha256', 'zzzzyyyyxxxxwwww')]);

    $browser = ($this->pending)();
    $browser->post('/two-factor', ['recovery_code' => 'abcd-efgh-2345-67ab'])
        ->assertSessionHasErrors(['recovery_code' => 'That code is wrong or was already used.']);
    $browser->get('/profile')->assertRedirect('/login');
    $browser->post('/two-factor', ['recovery_code' => 'zzzz-yyyy-xxxx-wwww'])->assertSessionHasNoErrors()->assertRedirect('/profile');
});

it('lets only one of two requests use a code', function (Closure $code, bool $isRecoveryCode): void {
    atTheSameMoment(
        prepare: function () use ($code, $isRecoveryCode): array {
            $user = User::factory()->withTwoFactor(SECRET)->create([
                'two_factor_recovery_codes' => [hash('sha256', 'abcdefgh234567ab')],
            ]);
            $attempt = fn () => app(VerifyTwoFactorAction::class)(User::findOrFail($user->id), new TwoFactorDto($code(), $isRecoveryCode));

            return [$user, [$attempt, $attempt]];
        },
        assert: fn (array $results) => expect($results)->toEqualCanonicalizing(['done', ValidationException::class]),
    );
})->with([
    'from the app' => [fn (): string => twoFactorCode(SECRET), false],
    'for recovery' => [fn (): string => 'abcdefgh234567ab', true],
]);

it('refuses the sixth code in a minute, from any session and address', function (string $cache): void {
    config(['cache.default' => $cache]);
    ($this->storeRecoveryCodes)('abcdefgh234567ab');

    foreach (range(1, 5) as $attempt) {
        // Both kinds count together.
        $field = $attempt % 2 === 0 ? 'recovery_code' : 'code';
        ($this->pending)()->post('/two-factor', [$field => '000000'])
            ->assertSessionHasErrors([$field => 'That code is wrong or was already used.']);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);
    $browser = ($this->pending)();
    $browser->post('/two-factor', ['code' => twoFactorCode(SECRET)])
        ->assertSessionHasErrors(['code' => 'Too many attempts. Try again in 60 seconds.']);
    $browser->post('/two-factor', ['recovery_code' => 'abcdefgh234567ab'])->assertSessionHasErrors('recovery_code');
    $browser->get('/profile')->assertRedirect('/login');

    $this->travel(61)->seconds();
    $browser->post('/two-factor', ['code' => twoFactorCode(SECRET)])->assertSessionHasNoErrors()->assertRedirect('/profile');
})->with(['array', 'database']);

it('forgets wrong codes after a right one', function (): void {
    foreach (range(0, 1) as $steps) {
        $browser = ($this->pending)();

        foreach (range(1, 4) as $ignored) {
            $browser->post('/two-factor', ['code' => '000000']);
        }

        $browser->post('/two-factor', ['code' => twoFactorCode(SECRET, $steps)])->assertSessionHasNoErrors()->assertRedirect('/');
    }
});

it('no longer accepts a code once the login has ended', function (Closure $end): void {
    $browser = ($this->pending)();
    $browser->get('/two-factor')->assertOk();

    $end();

    $browser->post('/two-factor', ['code' => twoFactorCode(SECRET)])->assertRedirect('/login');
    $browser->get('/two-factor')->assertRedirect('/login');
    $browser->get('/profile')->assertRedirect('/login');
})->with([
    'after ten minutes' => [fn () => test()->travel(601)->seconds()],
    'with a new password' => [fn () => User::sole()->update(['password' => 'another-long-password'])],
    'when two-factor is turned off' => [fn () => User::sole()->forceFill(['two_factor_confirmed_at' => null])->save()],
    'with the account' => [fn () => User::sole()->delete()],
]);

it('still accepts a code after nine minutes', function (): void {
    $browser = ($this->pending)();
    $this->travel(9)->minutes();

    $browser->post('/two-factor', ['code' => twoFactorCode(SECRET)])->assertSessionHasNoErrors()->assertRedirect('/');
});

it('refuses codes when the secret cannot be decrypted, says why, and still takes recovery codes', function (): void {
    ($this->storeRecoveryCodes)('abcdefgh234567ab');
    DB::table('users')->update(['two_factor_secret' => 'encrypted under another key']);
    $browser = ($this->pending)();
    $code = twoFactorCode(SECRET);

    $browser->post('/two-factor', ['code' => $code])->assertSessionHasErrors('code');
    $browser->get('/profile')->assertRedirect('/login');

    expect($this->logged)->toHaveCount(1)
        ->and($this->logged[0])->toContain("user {$this->user->id} ")->toContain('APP_KEY')->not->toContain($code)->not->toContain('another key');

    $browser->post('/two-factor', ['recovery_code' => 'abcdefgh234567ab'])->assertSessionHasNoErrors()->assertRedirect('/profile');
});

it('asks for no code while two-factor login is only being set up', function (): void {
    $this->user->forceFill(['two_factor_confirmed_at' => null])->save();

    $this->post('/login', ['email' => 'maya@acme.example', 'password' => 'a-long-password'])->assertRedirect('/');
    $this->assertAuthenticatedAs($this->user);
});

it('refuses a right code when two-factor login was turned off a moment ago', function (): void {
    $this->user->forceFill(['two_factor_confirmed_at' => null])->save();

    app(VerifyTwoFactorAction::class)($this->user, new TwoFactorDto(twoFactorCode(SECRET), false));
})->throws(ValidationException::class);

it('takes 20 wrong codes of an account in a day, then only a recovery code', function (string $cache): void {
    config(['cache.default' => $cache]);
    ($this->storeRecoveryCodes)('abcdefgh234567ab', 'zzzzyyyyxxxxwwww');
    $wrong = fn (string $field = 'code') => ($this->pending)()->post('/two-factor', [$field => $field === 'code' ? '000000' : 'aaaa-aaaa-aaaa-aaaa']);

    foreach (range(1, 20) as $number) {
        $wrong()->assertSessionHasErrors(['code' => 'That code is wrong or was already used.']);
        // Neither of these counts, and the right code takes back none of the wrong ones.
        $wrong('recovery_code')->assertSessionHasErrors(['recovery_code' => 'That code is wrong or was already used.']);

        if ($number === 10) {
            ($this->pending)()->post('/two-factor', ['code' => twoFactorCode(SECRET)])->assertSessionHasNoErrors();
        }

        $this->travel(61)->seconds();
    }

    $browser = ($this->pending)();
    $browser->post('/two-factor', ['code' => twoFactorCode(SECRET)])->assertSessionHasErrors([
        'code' => 'Too many wrong codes for this account today. Use a recovery code, or try again in 24 hours.',
    ]);
    $browser->get('/profile')->assertRedirect('/login');
    $browser->post('/two-factor', ['recovery_code' => 'abcd-efgh-2345-67ab'])->assertSessionHasNoErrors();
    $browser->get('/profile')->assertOk();

    $this->travel(24)->hours();
    ($this->pending)()->post('/two-factor', ['code' => twoFactorCode(SECRET)])->assertSessionHasNoErrors();
})->with(['array', 'database']);
