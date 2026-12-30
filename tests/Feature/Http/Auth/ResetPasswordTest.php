<?php

declare(strict_types=1);

use App\Actions\Auth\ResetPasswordAction;
use App\DTOs\Auth\ResetPasswordDto;
use App\Mail\BrandedMail;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

const LINK_REFUSED = 'This link no longer works. Ask for a new one.';

beforeEach(function (): void {
    $this->freezeSecond();
    // Every refused link, and every mail, waits for a second.
    Sleep::fake();
    mailOn();

    $this->user = User::factory()->create(['email' => 'maya@acme.example', 'password' => 'a-long-password']);
    $this->ask = fn (string $email): TestResponse => $this->post('/forgot-password', ['email' => $email])
        ->assertSessionHasNoErrors()->assertRedirect('/forgot-password');
    // The links that were mailed, oldest first.
    $this->links = fn (): array => Mail::sent(BrandedMail::class)->map(fn (BrandedMail $mail): string => $mail->link)->all();
    $this->token = fn (string $link): string => Str::between($link, '/reset-password/', '?');
    $this->reset = fn (string $token, array $changes = []): TestResponse => $this->post('/reset-password', [
        'token' => $token,
        'email' => 'maya@acme.example',
        'password' => 'another-long-password',
        'password_confirmation' => 'another-long-password',
        ...$changes,
    ]);
    $this->hasPassword = fn (string $password): bool => Hash::check($password, $this->user->fresh()->password);
});

it('mails a link on APP_URL to the holder of the address, whatever host the request names', function (): void {
    config(['app.url' => 'https://laradar.example']);

    $this->post('http://evil.example/forgot-password', ['email' => 'Maya@Acme.Example'], ['Host' => 'evil.example']);

    Mail::assertSentCount(1);
    Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail): bool => $mail->hasTo('maya@acme.example')
        && Str::isMatch('~^https://laradar\.example/reset-password/[0-9a-f]{64}\?email=maya%40acme\.example$~', $mail->link)
        && ! str_contains($mail->render(), 'evil.example'));
});

it('answers alike for a known, an unknown and a just-mailed address, and looks nobody up before that', function (): void {
    // Keeps what would run after the response.
    $deferred = new class extends DeferredCallbackCollection
    {
        public function invokeWhen(?Closure $when = null): void {}

        public function runAll(): void
        {
            array_map(fn (callable $callback) => $callback(), $this->callbacks);
            $this->callbacks = [];
        }
    };
    $this->app->instance(DeferredCallbackCollection::class, $deferred);
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $answers = [];

    foreach (['maya@acme.example', 'sam@acme.example', 'maya@acme.example'] as $email) {
        $answers[] = [
            ($this->ask)($email)->assertInertiaFlash('notice')->getContent(),
            $this->get('/forgot-password')->getContent(),
        ];

        expect($queries)->toBe([]);
        $deferred->runAll();
        // Or the test could not fail.
        expect($queries)->not->toBe([]);
        $queries = [];
    }

    expect($answers[1])->toBe($answers[0])->and($answers[2])->toBe($answers[0])
        ->and($answers[0][1])->toContain('on its way');
    Mail::assertSentCount(1);
});

it('gives a new password once, ends all sessions, and signs nobody in', function (): void {
    $browser = browser();
    $browser->post('/login', ['email' => 'maya@acme.example', 'password' => 'a-long-password']);
    $browser->get('/profile')->assertOk();

    browser()->post('/forgot-password', ['email' => 'maya@acme.example']);
    $token = ($this->token)(($this->links)()[0]);

    // Opening it changes nothing, however often.
    foreach ([1, 2] as $ignored) {
        browser()->get("/reset-password/{$token}?email=maya%40acme.example")->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Auth/ResetPassword')
                ->where('token', $token)
                ->where('email', 'maya@acme.example'));
    }

    $other = browser();
    $other->post('/reset-password', [
        'token' => $token, 'email' => 'Maya@Acme.Example',
        'password' => 'another-long-password', 'password_confirmation' => 'another-long-password',
    ])->assertRedirect('/login')->assertInertiaFlash('notice', 'Your password is changed. Log in with the new one.');

    $other->get('/profile')->assertRedirect('/login');
    $browser->get('/profile')->assertRedirect('/login');
    expect(($this->hasPassword)('another-long-password'))->toBeTrue();

    ($this->reset)($token, ['password' => 'a-third-long-password', 'password_confirmation' => 'a-third-long-password'])
        ->assertSessionHasErrors(['email' => LINK_REFUSED]);
    expect(($this->hasPassword)('another-long-password'))->toBeTrue();
});

it('gives one password when a link is used twice at the same moment', function (): void {
    atTheSameMoment(
        function (): array {
            $user = User::factory()->create(['email' => 'lee@acme.example']);
            $token = Password::createToken($user);
            $attempt = fn (string $password): Closure => function () use ($token, $password): void {
                // It keeps the connection that made the token, which the attempts must not share.
                app()->forgetInstance('auth.password');

                app(ResetPasswordAction::class)(new ResetPasswordDto('lee@acme.example', $token, $password))
                    || throw new RuntimeException('refused');
            };

            return [$user, [$attempt('the-first-password'), $attempt('the-second-password')]];
        },
        function (array $outcomes): void {
            $stored = User::query()->where('email', 'lee@acme.example')->sole()->password;

            expect($outcomes)->toEqualCanonicalizing(['done', RuntimeException::class])
                ->and(Hash::check($outcomes[0] === 'done' ? 'the-first-password' : 'the-second-password', $stored))->toBeTrue();
        },
    );
});

it('refuses a wrong link without waiting for somebody who has locked the user', function (): void {
    $default = config('database.default');
    $settings = config("database.connections.{$default}");
    // The other connections see only what is committed, so this is, and is deleted at the end.
    config([
        'database.connections.committed' => $settings,
        'database.connections.holder' => $settings,
        'database.default' => 'committed',
    ]);
    app()->forgetInstance('auth.password');

    try {
        $user = User::factory()->create(['email' => 'lee@acme.example']);
        $token = Password::createToken($user);
        DB::connection('holder')->beginTransaction();
        DB::connection('holder')->table('users')->where('id', $user->id)->lockForUpdate()->sole();
        DB::statement("SET lock_timeout = '300ms'");
        $reset = fn (string $token): bool => app(ResetPasswordAction::class)(
            new ResetPasswordDto('lee@acme.example', $token, 'another-long-password'),
        );

        expect($reset(str_repeat('a', 64)))->toBeFalse()
            // The right one does wait, which shows that the row is locked.
            ->and(fn () => $reset($token))->toThrow(QueryException::class, 'lock timeout');
    } finally {
        DB::connection('holder')->rollBack();
        DB::table('users')->delete();
        DB::table('password_reset_tokens')->delete();
        config(['database.default' => $default]);
        DB::purge('committed');
        DB::purge('holder');
        app()->forgetInstance('auth.password');
    }
});

it('still asks for a two-factor code after a reset', function (): void {
    $this->user = User::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create();
    ($this->reset)(Password::createToken($this->user), ['email' => $this->user->email])->assertRedirect('/login');

    $this->post('/login', ['email' => $this->user->email, 'password' => 'another-long-password'])->assertRedirect('/two-factor');
    $this->assertGuest();
});

it('works for an hour, and until a newer link is made', function (): void {
    ($this->ask)('maya@acme.example');
    $this->travel(61)->seconds();
    ($this->ask)('maya@acme.example');
    [$old, $new] = array_map($this->token, ($this->links)());

    ($this->reset)($old)->assertSessionHasErrors(['email' => LINK_REFUSED]);

    $this->travel(60)->minutes();
    $this->travel(1)->seconds();
    ($this->reset)($new)->assertSessionHasErrors(['email' => LINK_REFUSED]);
    expect(($this->hasPassword)('a-long-password'))->toBeTrue();

    $this->travel(-2)->seconds();
    ($this->reset)($new)->assertSessionHasNoErrors()->assertRedirect('/login');
    expect(($this->hasPassword)('another-long-password'))->toBeTrue();
});

it('says the same of every link that does not work', function (array $changes): void {
    ($this->reset)(Password::createToken($this->user), $changes)
        ->assertSessionHasErrors([array_key_first($changes) === 'token' && blank($changes['token']) ? 'token' : 'email' => LINK_REFUSED]);

    expect(($this->hasPassword)('a-long-password'))->toBeTrue();
    $this->assertGuest();
})->with([
    'unknown address' => [['email' => 'sam@acme.example']],
    'no address' => [['email' => '']],
    'not an address' => [['email' => 'maya']],
    'wrong token' => [['token' => str_repeat('a', 64)]],
    'no token' => [['token' => '']],
]);

it('takes a second to refuse a link, whether or not there is an account', function (string $email, bool $hasLink): void {
    if ($hasLink) {
        Password::createToken($this->user);
    }

    $slept = 0;
    Sleep::whenFakingSleep(function ($duration) use (&$slept): void {
        $slept += $duration->totalMicroseconds;
    });
    $startedAt = microtime(true);

    ($this->reset)(str_repeat('a', 64), ['email' => $email])->assertSessionHasErrors(['email' => LINK_REFUSED]);

    // The wait that was left, and the work before it.
    expect($slept + (microtime(true) - $startedAt) * 1_000_000)->toBeGreaterThanOrEqual(1_000_000);
})->with([
    'no account' => ['sam@acme.example', false],
    'an account without a link' => ['maya@acme.example', false],
    'an account with a link' => ['maya@acme.example', true],
]);

it('refuses a password that is short or not repeated, and leaves the link usable', function (): void {
    $token = Password::createToken($this->user);

    ($this->reset)($token, ['password' => 'eleven-char', 'password_confirmation' => 'eleven-char'])
        ->assertSessionHasErrors('password');
    ($this->reset)($token, ['password_confirmation' => 'a-different-password'])->assertSessionHasErrors('password');
    ($this->reset)($token)->assertSessionHasNoErrors();
});

it('refuses the sixth request in a minute from one address', function (string $url): void {
    $token = Password::createToken($this->user);
    $send = fn (int $number): TestResponse => $this->post($url, [
        'email' => "somebody-{$number}@acme.example", 'token' => $token,
        'password' => 'another-long-password', 'password_confirmation' => 'another-long-password',
    ]);

    $isRefused = fn (): bool => str_contains(print_r(session('errors'), true), 'Too many attempts');

    foreach (range(1, 5) as $number) {
        $send($number);
        expect($isRefused())->toBeFalse();
    }

    $send(6)->assertSessionHasErrors(['email' => 'Too many attempts. Try again in 60 seconds.']);

    $this->travel(61)->seconds();
    $send(7);
    expect($isRefused())->toBeFalse();
})->with(['/forgot-password', '/reset-password']);

it('keeps the token out of the session in plain text', function (bool $isEncrypted): void {
    // Without encryption it can be found, which shows that the test can fail.
    config(['session.encrypt' => $isEncrypted]);
    $token = Password::createToken($this->user);
    $browser = browser();
    $browser->get("/reset-password/{$token}?email=maya%40acme.example")->assertOk();

    $found = fn (): bool => str_contains(implode("\n", sessionPayloads()), $token);
    expect($found())->toBe(! $isEncrypted);

    $browser->post('/reset-password', [
        'token' => $token, 'email' => 'maya@acme.example', 'password' => 'short', 'password_confirmation' => 'short',
    ])->assertSessionHasErrors('password');
    expect($found())->toBe(! $isEncrypted);
})->with(['encrypted' => [true], 'not encrypted' => [false]]);

it('answers the same when the mail cannot be sent, and logs no link', function (): void {
    $right = [($this->ask)('maya@acme.example')->getContent(), $this->get('/forgot-password')->getContent()];
    $this->travel(61)->seconds();

    Mail::swap(Mail::getFacadeRoot()->manager);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    $logged = [];
    Log::listen(function (MessageLogged $message) use (&$logged): void {
        $logged[] = json_encode([$message->message, $message->context]);
    });

    expect([($this->ask)('maya@acme.example')->getContent(), $this->get('/forgot-password')->getContent()])->toBe($right)
        ->and($logged)->toHaveCount(1)
        ->and($logged[0])->toContain('A mail could not be sent.')->not->toContain('reset-password')->not->toContain('maya@');
});

it('says that mail is off', function (bool $isOn): void {
    config(['mail.default' => $isOn ? 'smtp' : 'array']);

    $this->get('/forgot-password')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Auth/ForgotPassword')
        ->where('is_mail_on', $isOn));
})->with(['on' => [true], 'off' => [false]]);

it('is for guests', function (): void {
    $this->actingAs($this->user);

    $this->get('/forgot-password')->assertRedirect('/');
    $this->get('/reset-password/abc')->assertRedirect('/');
    ($this->reset)(Password::createToken($this->user))->assertRedirect('/');
    expect(($this->hasPassword)('a-long-password'))->toBeTrue();
});

it('opens for an odd address', function (): void {
    $this->get('/reset-password/abc?email[]=x')->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('email', ''));
});
