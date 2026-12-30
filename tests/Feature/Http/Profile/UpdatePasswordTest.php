<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

const NEW_PASSWORD = [
    'current_password' => 'a-long-password',
    'password' => 'another-long-password',
    'password_confirmation' => 'another-long-password',
];

beforeEach(function (): void {
    $this->user = User::factory()->create(['email' => 'maya@acme.example', 'password' => 'a-long-password']);
    $this->logIn = function (string $password = 'a-long-password'): object {
        $browser = browser();
        $browser->post('/login', ['email' => 'maya@acme.example', 'password' => $password]);

        return $browser;
    };
});

it('keeps this session under a new id and ends all others', function (): void {
    [$here, $elsewhere] = [($this->logIn)(), ($this->logIn)()];
    $here->get('/profile')->assertOk();
    $elsewhere->get('/profile')->assertOk();
    $before = clone $here;
    $ids = fn (): array => DB::table('sessions')->pluck('id')->all();
    $idsBefore = $ids();

    $here->send('PUT', '/profile/password', NEW_PASSWORD)->assertRedirect('/profile')
        ->assertInertiaFlash('notice', 'Your password is changed. You are logged out everywhere else.');

    // The row of the old id is gone, and only that one.
    expect(array_diff($idsBefore, $ids()))->toHaveCount(1);

    $here->get('/profile')->assertOk();
    $elsewhere->get('/profile')->assertRedirect('/login');
    $before->get('/profile')->assertRedirect('/login');
});

it('lets only the new password log in afterwards', function (): void {
    ($this->logIn)()->send('PUT', '/profile/password', NEW_PASSWORD)->assertRedirect('/profile');

    ($this->logIn)()->get('/profile')->assertRedirect('/login');
    ($this->logIn)('another-long-password')->get('/profile')->assertOk();
});

it('changes nothing without the current password, or for a password that will not do', function (array $changes, string $field): void {
    $this->actingAs($this->user)->put('/profile/password', [...NEW_PASSWORD, ...$changes])->assertSessionHasErrors($field);

    expect(Hash::check('a-long-password', $this->user->fresh()->password))->toBeTrue();
})->with([
    'wrong current password' => [['current_password' => 'wrong'], 'current_password'],
    'no current password' => [['current_password' => ''], 'current_password'],
    '11 characters' => [['password' => 'eleven-char', 'password_confirmation' => 'eleven-char'], 'password'],
    'not repeated' => [['password_confirmation' => 'something-else'], 'password'],
]);

it('refuses the sixth guess in a minute, even the right one', function (): void {
    $this->freezeTime();
    $this->actingAs($this->user);

    foreach (range(1, 5) as $ignored) {
        $this->put('/profile/password', [...NEW_PASSWORD, 'current_password' => 'wrong']);
    }

    $this->put('/profile/password', NEW_PASSWORD)->assertSessionHasErrors('current_password');

    expect(Hash::check('a-long-password', $this->user->fresh()->password))->toBeTrue();
});

it('makes an earlier reset link useless', function (): void {
    $token = Password::createToken($this->user);

    $this->actingAs($this->user)->put('/profile/password', NEW_PASSWORD)->assertSessionHasNoErrors();

    expect(Password::tokenExists($this->user->fresh(), $token))->toBeFalse();
});
